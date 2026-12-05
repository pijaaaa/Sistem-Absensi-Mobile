<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\LeaveRequest;
use Illuminate\Support\Facades\Cache;

/** Jumlah antrean yang menunggu keputusan di web admin (badge sidebar). Di-cache sebentar. */
class PendingCounts
{
    /** @return array<string, int> kunci modul → jumlah */
    public static function web(): array
    {
        return Cache::remember('pending-counts:web', 60, fn () => [
            'leave_requests' => LeaveRequest::where('status', 'pending')
                ->whereHas('employee.user', fn ($u) => $u->where('role', 'manager_department'))->count(),
            'attendance_corrections' => AttendanceCorrection::where('status', 'pending')
                ->whereHas('employee.user', fn ($u) => $u->where('role', 'manager_department'))->count(),
            'attendance_approval' => Attendance::where('approval_status', 'pending')->where('is_backup_device', true)->count(),
            'review' => Attendance::where(fn ($q) => $q->where('review_flag', true)->orWhere('time_trust', 'suspect'))
                ->whereNull('review_status')->count(),
        ]);
    }

    public static function flush(): void
    {
        Cache::forget('pending-counts:web');
    }
}
