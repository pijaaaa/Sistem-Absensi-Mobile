<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use Carbon\Carbon;

class SummaryService
{
    public function __construct(
        private ScheduleService $schedule,
        private LeaveRequestService $leave,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function monthly(Employee $employee, int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $attendances = $employee->attendances()
            ->counted()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get();

        $present = $attendances->whereNotNull('check_in_at')->where('is_absent', false);
        $absents = $attendances->where('is_absent', true);

        $leaves = $employee->leaveRequests()
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->get();

        $autoAlfa = 0;

        try {
            $workSchedule = \App\Models\WorkSchedule::current();

            if ($workSchedule && $workSchedule->end_time) {
                $timezone = $workSchedule->timezone ?: config('app.timezone', 'Asia/Jakarta');
                $now = Carbon::now($timezone);

                // Tanggal dibanding sebagai string di zona jadwal (cursor = tanggal tanpa jam).
                $today = $now->toDateString();
                $joined = $this->joinedOn($employee);
                $cursor = $start->copy();
                $attendanceByDate = $attendances->keyBy(fn($a) => $a->date->toDateString());

                $maxIterations = 31;
                $iterations = 0;

                while ($cursor->lessThanOrEqualTo($end) && $iterations < $maxIterations) {
                    $iterations++;

                    $dateKey = $cursor->toDateString();

                    // Hari mendatang & hari bergabung (atau sebelumnya) bukan alfa.
                    if ($dateKey > $today || ($joined !== null && $dateKey <= $joined)) {
                        $cursor->addDay();
                        continue;
                    }

                    $att = $attendanceByDate->get($dateKey);

                    if ($this->schedule->isWorkday($cursor) &&
                        (!$att || !$att->check_in_at) &&
                        !$att?->is_absent) {

                        $hasLeave = $leaves->first(fn($l) =>
                            $cursor->betweenIncluded($l->start_date, $l->end_date)
                        );

                        if (!$hasLeave) {
                            if ($dateKey < $today) {
                                $autoAlfa++;
                            } else {
                                try {
                                    $endTime = Carbon::parse($cursor->toDateString() . ' ' . $workSchedule->end_time, $timezone);
                                    if ($now->isAfter($endTime)) {
                                        $autoAlfa++;
                                    }
                                } catch (\Exception $e) {
                                    \Log::warning('Failed to parse end_time in monthly', [
                                        'date' => $cursor->toDateString(),
                                        'error' => $e->getMessage()
                                    ]);
                                }
                            }
                        }
                    }

                    $cursor->addDay();
                }
            }
        } catch (\Exception $e) {
            \Log::error('Auto-alfa calculation failed in monthly', [
                'employee_id' => $employee->id,
                'year' => $year,
                'month' => $month,
                'error' => $e->getMessage()
            ]);
            $autoAlfa = 0;
        }

        $lateCount = ['green' => 0, 'yellow' => 0, 'red' => 0];

        foreach ($present as $attendance) {
            if ($attendance->late_minutes <= 0) {
                continue;
            }

            $key = $attendance->late_level ?: 'green';

            if (isset($lateCount[$key])) {
                $lateCount[$key]++;
            }
        }

        $leaveDays = ['cuti' => 0, 'sakit' => 0, 'izin' => 0, 'dinas' => 0];

        foreach ($leaves as $leave) {
            $leaveDays[$leave->type] += $this->leave->workingDaysWithin($leave, $start, $end);
        }

        return [
            'year' => $year,
            'month' => $month,
            'hadir' => $present->count(),
            'telat' => [
                'toleransi' => $lateCount['green'],
                'kuning' => $lateCount['yellow'],
                'merah' => $lateCount['red'],
            ],
            'total_menit_telat' => (int) $present->sum('late_minutes'),
            'cuti' => $leaveDays['cuti'],
            'sakit' => $leaveDays['sakit'],
            'izin' => $leaveDays['izin'],
            'dinas' => $leaveDays['dinas'],
            'libur' => $this->nonWorkingDays($start, $end),
            'alfa' => $absents->count() + $autoAlfa,
            'sisa_cuti' => $this->leave->availableBalance($employee),
            // Jam kerja aktif, agar app tidak menulis 08:00–17:00 secara statis.
            'jam_masuk' => substr((string) \App\Models\WorkSchedule::current()?->start_time, 0, 5) ?: null,
            'jam_pulang' => substr((string) \App\Models\WorkSchedule::current()?->end_time, 0, 5) ?: null,
            'calendar' => $this->calendar($employee, $start, $end, $attendances, $leaves),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function calendar(Employee $employee, Carbon $start, Carbon $end, $attendances, $leaves): array
    {
        $byDate = $attendances->keyBy(fn ($a) => $a->date->toDateString());
        $days = [];

        $cursor = $start->copy();

        while ($cursor->lessThanOrEqualTo($end)) {
            $key = $cursor->toDateString();
            $attendance = $byDate->get($key);
            $leave = $leaves->first(fn ($l) => $cursor->betweenIncluded($l->start_date, $l->end_date));

            $days[] = [
                'date' => $key,
                'status' => $this->dayStatus($cursor, $attendance, $leave, $this->joinedOn($employee)),
                'check_in' => $attendance?->check_in_at?->format('H:i'),
                'check_out' => $attendance?->check_out_at?->format('H:i'),
                'late_minutes' => $attendance?->late_minutes,
                'late_level' => $attendance?->late_level,
            ];

            $cursor->addDay();
        }

        return $days;
    }

    /** Tanggal bergabung (Y-m-d, zona jadwal); hari itu sendiri tidak dihitung alfa, sama dengan MarkAbsentees. */
    private function joinedOn(Employee $employee): ?string
    {
        return $employee->created_at
            ?->copy()->setTimezone(config('app.schedule_timezone'))->toDateString();
    }

    private function dayStatus(Carbon $day, ?Attendance $attendance, ?LeaveRequest $leave, ?string $joined = null): string
    {
        if ($attendance && $attendance->check_in_at) {
            return match (true) {
                $attendance->late_minutes <= 0, $attendance->late_level === 'green' => 'hadir',
                $attendance->late_level === 'yellow' => 'telat_kuning',
                default => 'telat_merah',
            };
        }

        if ($attendance && $attendance->is_absent) {
            return 'alfa';
        }

        if ($leave) {
            return $leave->type;
        }

        if (! $this->schedule->isWorkday($day)) {
            return 'libur';
        }

        if ($joined !== null && $day->toDateString() <= $joined) {
            return 'kosong';
        }

        try {
            $workSchedule = \App\Models\WorkSchedule::current();

            if ($workSchedule && $workSchedule->end_time) {
                $timezone = $workSchedule->timezone ?: config('app.timezone', 'Asia/Jakarta');
                $now = Carbon::now($timezone);

                if ($day->toDateString() < $now->toDateString()) {
                    return 'alfa';
                }

                if ($day->toDateString() === $now->toDateString()) {
                    try {
                        $endTime = Carbon::parse($day->toDateString() . ' ' . $workSchedule->end_time, $timezone);
                        if ($now->isAfter($endTime)) {
                            return 'alfa';
                        }
                    } catch (\Exception $e) {
                        \Log::warning('Failed to parse work schedule end_time', [
                            'end_time' => $workSchedule->end_time,
                            'error' => $e->getMessage()
                        ]);
                    }
                }
            }
        } catch (\Exception $e) {
            \Log::error('Auto-alfa detection failed in dayStatus', [
                'date' => $day->toDateString(),
                'error' => $e->getMessage()
            ]);
        }

        return 'kosong';
    }

    private function nonWorkingDays(Carbon $start, Carbon $end): int
    {
        $count = 0;
        $cursor = $start->copy();

        while ($cursor->lessThanOrEqualTo($end)) {
            if (! $this->schedule->isWorkday($cursor)) {
                $count++;
            }
            $cursor->addDay();
        }

        return $count;
    }

    /**
     * @return array<string, mixed>
     */
    public function teamStats(Employee $manager, Carbon $day): array
    {
        $employeeIds = Employee::where('department_id', $manager->department_id)
            ->where('is_active', true)
            ->whereHas('user', fn ($q) => $q->where('role', 'karyawan'))
            ->pluck('id');

        $attendances = Attendance::whereIn('employee_id', $employeeIds)
            ->whereDate('date', $day->toDateString())
            ->get();

        $present = $attendances->whereNotNull('check_in_at');
        $late = $present->filter(fn ($a) => $a->late_minutes > 0 && $a->late_level !== 'green');
        $presentIds = $present->pluck('employee_id');

        return [
            'date' => $day->toDateString(),
            'is_workday' => $this->schedule->isWorkday($day),
            'total_karyawan' => $employeeIds->count(),
            'hadir' => $present->count(),
            'telat' => $late->count(),
            'belum_absen' => max(0, $employeeIds->count() - $presentIds->unique()->count()),
        ];
    }
}
