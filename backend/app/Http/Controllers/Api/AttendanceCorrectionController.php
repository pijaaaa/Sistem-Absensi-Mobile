<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceCorrection;
use App\Models\WorkSchedule;
use App\Services\AttendanceCorrectionService;
use App\Services\NotificationService;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Koreksi absen: karyawan mengajukan jam masuk/pulang yang terlewat, atasan memutuskan. */
class AttendanceCorrectionController extends Controller
{
    /** Batas mundur pengajuan koreksi. */
    private const MAX_DAYS_BACK = 30;

    public function __construct(
        private ScheduleService $schedule,
        private AttendanceCorrectionService $corrections,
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

        $this->corrections->ensureApplicable($employee->attendances()->whereDate('date', $data['date'])->first(), $data['type'], $at);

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
            sprintf('%s mengajukan koreksi %s %s pukul %s.', $employee->name, AttendanceCorrectionService::typeLabel($data['type']), $data['date'], $data['time']),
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
        $this->corrections->approve($correction, $request->user()->id);

        return response()->json(['success' => true, 'message' => 'Koreksi disetujui.', 'data' => $this->payload($correction->fresh('approver'))]);
    }

    public function reject(Request $request, AttendanceCorrection $correction): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [
            'reason.required' => 'Alasan penolakan wajib diisi.',
        ]);
        $this->authorizeApproval($request, $correction);
        $this->corrections->reject($correction, $request->user()->id, $data['reason']);

        return response()->json(['success' => true, 'message' => 'Koreksi ditolak.', 'data' => $this->payload($correction->fresh('approver'))]);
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
