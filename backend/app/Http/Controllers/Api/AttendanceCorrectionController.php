<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\LatenessRule;
use App\Models\WorkSchedule;
use App\Services\EarlyLeaveService;
use App\Services\LatenessService;
use App\Services\NotificationService;
use App\Services\ScheduleService;
use App\Support\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Koreksi absen: karyawan mengajukan jam masuk/pulang yang terlewat, atasan memutuskan. */
class AttendanceCorrectionController extends Controller
{
    /** Batas mundur pengajuan koreksi. */
    private const MAX_DAYS_BACK = 30;

    public function __construct(
        private ScheduleService $schedule,
        private LatenessService $lateness,
        private EarlyLeaveService $earlyLeave,
        private NotificationService $notifier,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'type' => ['required', 'in:check_in,check_out'],
            'time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan wajib diisi.',
            'reason.min' => 'Alasan minimal 5 karakter.',
        ]);

        $employee = $request->user()->employee;
        if (! $employee) {
            return $this->error('Profil karyawan tidak ditemukan.');
        }

        $tz = WorkSchedule::current()?->timezone ?? config('app.timezone');
        $at = Carbon::parse($data['date'].' '.$data['time'], $tz);
        $today = Carbon::now($tz)->startOfDay();

        if ($at->isFuture()) {
            return $this->error('Waktu koreksi tidak boleh di masa depan.');
        }
        if ($at->copy()->startOfDay()->lt($today->copy()->subDays(self::MAX_DAYS_BACK))) {
            return $this->error('Koreksi hanya bisa diajukan maksimal '.self::MAX_DAYS_BACK.' hari ke belakang.');
        }
        if (! $this->schedule->isWorkday($at)) {
            return $this->error('Tanggal tersebut bukan hari kerja.');
        }

        $this->ensureApplicable($employee->attendances()->whereDate('date', $data['date'])->first(), $data['type'], $at);

        $duplicate = $employee->attendanceCorrections()
            ->whereDate('date', $data['date'])
            ->where('type', $data['type'])
            ->where('status', 'pending')
            ->exists();
        if ($duplicate) {
            return $this->error('Koreksi untuk tanggal dan jenis ini sudah diajukan dan menunggu persetujuan.');
        }

        $correction = $employee->attendanceCorrections()->create($data + ['status' => 'pending']);

        $this->notifier->sendMany(
            $this->notifier->approversFor($employee),
            'Koreksi absen',
            sprintf('%s mengajukan koreksi %s %s pukul %s.', $employee->name, $this->typeLabel($data['type']), $data['date'], $data['time']),
            ['type' => 'correction_request_new', 'id' => $correction->id],
            'correction_request_new_'.$correction->id,
        );

        return response()->json([
            'success' => true,
            'message' => 'Koreksi absen terkirim.',
            'data' => $this->payload($correction),
        ], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $items = $request->user()->employee?->attendanceCorrections()
            ->with('approver')
            ->latest('id')
            ->limit(100)
            ->get() ?? collect();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $items->map(fn (AttendanceCorrection $c) => $this->payload($c)),
        ]);
    }

    public function inbox(Request $request): JsonResponse
    {
        $user = $request->user();
        $departmentId = $user->employee?->department_id;

        $items = AttendanceCorrection::with('employee')
            ->where('status', 'pending')
            ->when(! $user->isSuperadmin(), fn ($q) => $q
                ->whereHas('employee', fn ($e) => $e
                    ->where('department_id', $departmentId)
                    ->whereHas('user', fn ($u) => $u->where('role', 'karyawan'))))
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $items->map(fn (AttendanceCorrection $c) => $this->payload($c) + ['employee' => $c->employee?->name]),
        ]);
    }

    public function approve(Request $request, AttendanceCorrection $correction): JsonResponse
    {
        $this->authorizeApproval($request, $correction);
        $this->ensurePending($correction);

        DB::transaction(function () use ($request, $correction) {
            $employee = $correction->employee;
            $schedule = WorkSchedule::current();
            $tz = $schedule?->timezone ?? config('app.timezone');
            $date = $correction->date->toDateString();
            $at = Carbon::parse($date.' '.substr($correction->time, 0, 5), $tz);
            $attendance = $employee->attendances()->whereDate('date', $date)->lockForUpdate()->first();

            // Kondisi bisa berubah sejak diajukan (mis. sudah absen pulang sendiri).
            $this->ensureApplicable($attendance, $correction->type, $at);

            if ($correction->type === 'check_in') {
                $start = Carbon::parse($date.' '.$schedule->start_time, $tz);
                $late = $this->lateness->evaluate($at, $start, LatenessRule::orderBy('from_minute')->get());
                $values = [
                    'check_in_at' => $at,
                    'late_minutes' => $late->minutes,
                    'late_level' => $late->color ?? 'green',
                    'is_absent' => false,
                    'location_id' => $employee->work_location_id,
                ];
                $attendance
                    ? $attendance->update($values)
                    : $employee->attendances()->create($values + ['date' => $date]);
            } else {
                $end = Carbon::parse($date.' '.$schedule->end_time, $tz);
                $attendance->update([
                    'check_out_at' => $at,
                    'early_leave_minutes' => $this->earlyLeave->minutes($at, $end),
                ]);
            }

            $correction->update(['status' => 'approved', 'approver_id' => $request->user()->id]);
        });

        AuditLogger::record('attendance_correction.approved', $correction, null, ['status' => 'approved']);
        $this->notifyRequester($correction);

        return response()->json(['success' => true, 'message' => 'Koreksi disetujui.', 'data' => $this->payload($correction->fresh('approver'))]);
    }

    public function reject(Request $request, AttendanceCorrection $correction): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [
            'reason.required' => 'Alasan penolakan wajib diisi.',
        ]);
        $this->authorizeApproval($request, $correction);
        $this->ensurePending($correction);

        $correction->update([
            'status' => 'rejected',
            'approver_id' => $request->user()->id,
            'rejection_reason' => $data['reason'],
        ]);

        AuditLogger::record('attendance_correction.rejected', $correction, null, ['status' => 'rejected']);
        $this->notifyRequester($correction);

        return response()->json(['success' => true, 'message' => 'Koreksi ditolak.', 'data' => $this->payload($correction->fresh('approver'))]);
    }

    /** check_out butuh absen masuk tanpa pulang & jam setelah masuk; check_in butuh belum ada absen masuk. */
    private function ensureApplicable(?Attendance $attendance, string $type, Carbon $at): void
    {
        if ($type === 'check_out') {
            if (! $attendance?->check_in_at) {
                throw ValidationException::withMessages(['type' => 'Belum ada absen masuk di tanggal ini. Ajukan koreksi absen masuk dulu.']);
            }
            if ($attendance->check_out_at) {
                throw ValidationException::withMessages(['type' => 'Absen pulang di tanggal ini sudah tercatat.']);
            }
            if ($at->lessThanOrEqualTo($attendance->check_in_at)) {
                throw ValidationException::withMessages(['time' => 'Jam pulang harus setelah jam masuk ('.$attendance->check_in_at->format('H:i').').']);
            }

            return;
        }

        if ($attendance?->check_in_at) {
            throw ValidationException::withMessages(['type' => 'Absen masuk di tanggal ini sudah tercatat.']);
        }
    }

    /** Sama dengan approval cuti: manager department yang sama (untuk karyawan) atau superadmin. */
    private function authorizeApproval(Request $request, AttendanceCorrection $correction): void
    {
        $user = $request->user();
        if ($user->isSuperadmin()) {
            return;
        }

        $requester = $correction->employee;
        $departmentId = $user->employee?->department_id;
        $sameDepartment = $departmentId
            && $requester?->department_id === $departmentId
            && $requester?->user?->role->value === 'karyawan';

        if (! $sameDepartment) {
            abort(403, 'Hanya manager department yang sama yang boleh memutuskan koreksi absen karyawan.');
        }
    }

    private function ensurePending(AttendanceCorrection $correction): void
    {
        if ($correction->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Koreksi sudah diputuskan.']);
        }
    }

    private function notifyRequester(AttendanceCorrection $correction): void
    {
        if ($user = $correction->employee?->user) {
            $this->notifier->send(
                $user,
                'Koreksi absen '.($correction->status === 'approved' ? 'disetujui' : 'ditolak'),
                sprintf('Koreksi %s %s %s.', $this->typeLabel($correction->type), $correction->date->toDateString(), $correction->status === 'approved' ? 'disetujui' : 'ditolak'),
                ['type' => 'correction_decision', 'id' => $correction->id],
            );
        }
    }

    private function typeLabel(string $type): string
    {
        return $type === 'check_in' ? 'absen masuk' : 'absen pulang';
    }

    private function payload(AttendanceCorrection $c): array
    {
        return [
            'id' => $c->id,
            'date' => $c->date->toDateString(),
            'type' => $c->type,
            'time' => substr((string) $c->time, 0, 5),
            'reason' => $c->reason,
            'status' => $c->status,
            'approver_name' => $c->approver?->name,
            'rejection_reason' => $c->rejection_reason,
            'created_at' => $c->created_at?->toIso8601String(),
            'decided_at' => $c->status === 'pending' ? null : $c->updated_at?->toIso8601String(),
        ];
    }

    private function error(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'errors' => (object) []], 422);
    }
}
