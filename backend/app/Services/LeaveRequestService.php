<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveRequestService
{
    public function __construct(private ScheduleService $schedule) {}

    public function create(Employee $employee, array $data): LeaveRequest
    {
        $start = Carbon::parse($data['start_date'])->startOfDay();
        $end = Carbon::parse($data['end_date'])->startOfDay();

        if ($end->lessThan($start)) {
            throw ValidationException::withMessages(['end_date' => 'Tanggal selesai harus setelah tanggal mulai.']);
        }

        $this->ensureNotOverlapping($employee, $start, $end);
        $this->ensureWithinBackdateLimit($data['type'], $start);

        if ($data['type'] === 'cuti') {
            $days = $this->workingDays($start, $end);
            // Kuota dipotong dari tahun tanggal mulai (sama dengan approve()); cuti
            // pending di tahun yang sama sudah "memesan" kuota itu.
            $year = (int) $start->year;
            $pendingDays = $employee->leaveRequests()
                ->where('type', 'cuti')
                ->where('status', 'pending')
                ->whereYear('start_date', $year)
                ->get()
                ->sum(fn (LeaveRequest $r) => $this->workingDays($r->start_date, $r->end_date));
            $available = max(0, $this->availableBalance($employee, $year) - $pendingDays);

            if ($available < $days) {
                throw ValidationException::withMessages([
                    'start_date' => sprintf(
                        'Pengajuan melebihi sisa kuota cuti Anda (%d hari tersisa, diminta %d hari).',
                        $available,
                        $days
                    )
                ]);
            }
        }

        return $employee->leaveRequests()->create([
            'type' => $data['type'],
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'reason' => $data['reason'] ?? null,
            'attachment_path' => $data['attachment_path'] ?? null,
            'status' => 'pending',
        ]);
    }

    public function approve(LeaveRequest $request, int $approverId): void
    {
        // Kunci baris agar dua approve bersamaan tidak memotong saldo dua kali / melebihi kuota.
        DB::transaction(function () use ($request, $approverId) {
            $leave = LeaveRequest::lockForUpdate()->findOrFail($request->id);

            if ($leave->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Pengajuan sudah diputuskan.']);
            }

            if ($leave->type === 'cuti') {
                $days = $this->workingDays($leave->start_date, $leave->end_date);
                $balanceId = $this->balanceFor($leave->employee, (int) $leave->start_date->year)->id;
                $balance = LeaveBalance::lockForUpdate()->findOrFail($balanceId);

                if ($balance->quota - $balance->used < $days) {
                    throw ValidationException::withMessages([
                        'status' => sprintf('Sisa kuota cuti tidak cukup (%d hari tersisa, diminta %d hari).', max(0, $balance->quota - $balance->used), $days),
                    ]);
                }

                $balance->increment('used', $days);
            }

            $leave->update(['status' => 'approved', 'approver_id' => $approverId]);
        });

        $request->refresh();
    }

    public function reject(LeaveRequest $request, int $approverId, ?string $reason): void
    {
        $request->update([
            'status' => 'rejected',
            'approver_id' => $approverId,
            'rejection_reason' => $reason,
        ]);
    }

    public function workingDays(Carbon $start, Carbon $end): int
    {
        $count = 0;
        $cursor = $start->copy();

        while ($cursor->lessThanOrEqualTo($end)) {
            if ($this->schedule->isWorkday($cursor)) {
                $count++;
            }
            $cursor->addDay();
        }

        return $count;
    }

    /** Hari kerja cuti yang jatuh di dalam [from, to]; aturan sama dengan pemotongan saldo. */
    public function workingDaysWithin(LeaveRequest $leave, Carbon $from, Carbon $to): int
    {
        $start = $leave->start_date->copy()->startOfDay()->max($from->copy()->startOfDay());
        $end = $leave->end_date->copy()->startOfDay()->min($to->copy()->startOfDay());

        return $start->greaterThan($end) ? 0 : $this->workingDays($start, $end);
    }

    public function availableBalance(Employee $employee, ?int $year = null): int
    {
        $year ??= $this->currentYear();
        $balance = $this->balanceFor($employee, $year);

        return max(0, $balance->quota - $balance->used);
    }

    public function balanceFor(Employee $employee, int $year): LeaveBalance
    {
        return LeaveBalance::firstOrCreate(
            ['employee_id' => $employee->id, 'year' => $year],
            ['quota' => (int) Setting::get('leave_quota_default', 12), 'used' => 0]
        );
    }

    private function ensureNotOverlapping(Employee $employee, Carbon $start, Carbon $end): void
    {
        $overlap = $employee->leaveRequests()
            ->where('status', '!=', 'rejected')
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => 'Rentang tanggal tumpang tindih dengan pengajuan lain.']);
        }
    }

    private function ensureWithinBackdateLimit(string $type, Carbon $start): void
    {
        $today = Carbon::now($this->timezone())->startOfDay();

        if (in_array($type, ['izin', 'sakit'], true)) {
            $limit = $today->copy()->subDays((int) Setting::get('max_backdated_days', 3));

            if ($start->lessThan($limit)) {
                throw ValidationException::withMessages(['start_date' => 'Pengajuan mundur melebihi batas yang diizinkan.']);
            }

            return;
        }

        if ($start->lessThan($today)) {
            throw ValidationException::withMessages(['start_date' => 'Tanggal mulai tidak boleh di masa lalu.']);
        }
    }

    public function currentYear(): int
    {
        return (int) Carbon::now($this->timezone())->year;
    }

    private function timezone(): string
    {
        return WorkSchedule::current()?->timezone ?? config('app.timezone');
    }
}
