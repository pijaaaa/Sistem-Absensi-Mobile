<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\LatenessRule;
use App\Models\WorkSchedule;
use App\Support\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Menerapkan / menolak koreksi absen; dipakai API (manager) dan web admin (HR). */
class AttendanceCorrectionService
{
    public function __construct(
        private LatenessService $lateness,
        private EarlyLeaveService $earlyLeave,
        private NotificationService $notifier,
    ) {}

    /** check_out butuh absen masuk tanpa pulang & jam setelah masuk; check_in butuh belum ada absen masuk. */
    public function ensureApplicable(?Attendance $attendance, string $type, Carbon $at): void
    {
        if ($type === 'check_out') {
            if (! $attendance?->check_in_at) {
                throw ValidationException::withMessages(['type' => 'Belum ada absen masuk di tanggal ini. Ajukan koreksi absen masuk dulu.']);
            }
            if ($attendance->check_out_at) {
                throw ValidationException::withMessages(['type' => 'Absen pulang di tanggal ini sudah tercatat.']);
            }
            // Kolom absen menyimpan jam dinding (zona jadwal), bukan UTC asli: baca di zona yang sama.
            $checkIn = Carbon::parse((string) $attendance->getRawOriginal('check_in_at'), $at->getTimezone());
            if ($at->lessThanOrEqualTo($checkIn)) {
                throw ValidationException::withMessages(['time' => 'Jam pulang harus setelah jam masuk ('.$attendance->check_in_at->format('H:i').').']);
            }

            return;
        }

        if ($attendance?->check_in_at) {
            throw ValidationException::withMessages(['type' => 'Absen masuk di tanggal ini sudah tercatat.']);
        }
    }

    public function approve(AttendanceCorrection $correction, int $approverId): void
    {
        $this->ensurePending($correction);

        DB::transaction(function () use ($correction, $approverId) {
            $employee = $correction->employee;
            $schedule = WorkSchedule::current();
            $tz = $schedule?->timezone ?? config('app.timezone');
            $date = $correction->date->toDateString();
            $at = Carbon::parse($date.' '.substr((string) $correction->time, 0, 5), $tz);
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

            $correction->update(['status' => 'approved', 'approver_id' => $approverId]);
        });

        AuditLogger::record('attendance_correction.approved', $correction, null, ['status' => 'approved']);
        $this->notifyRequester($correction);
    }

    public function reject(AttendanceCorrection $correction, int $approverId, string $reason): void
    {
        $this->ensurePending($correction);

        $correction->update([
            'status' => 'rejected',
            'approver_id' => $approverId,
            'rejection_reason' => $reason,
        ]);

        AuditLogger::record('attendance_correction.rejected', $correction, null, ['status' => 'rejected']);
        $this->notifyRequester($correction);
    }

    public static function typeLabel(string $type): string
    {
        return $type === 'check_in' ? 'absen masuk' : 'absen pulang';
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
            $decided = $correction->status === 'approved' ? 'disetujui' : 'ditolak';
            $this->notifier->send(
                $user,
                'Koreksi absen '.$decided,
                sprintf('Koreksi %s %s %s.', self::typeLabel($correction->type), $correction->date->toDateString(), $decided),
                ['type' => 'correction_decision', 'id' => $correction->id],
            );
        }
    }
}
