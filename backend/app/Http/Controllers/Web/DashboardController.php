<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\WorkLocation;
use App\Models\WorkSchedule;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(ScheduleService $schedule): View
    {
        $tz = WorkSchedule::current()?->timezone ?? config('app.schedule_timezone');
        $now = Carbon::now($tz);
        $today = $now->toDateString();

        // Cache hanya boleh berisi nilai primitif (cache.serializable_classes = false).
        $data = Cache::remember("dashboard:$today", 60, function () use ($now, $today, $schedule) {
            $activeEmployees = Employee::where('is_active', true)->count();

            $todayAttendances = Attendance::onDate($today)->counted()->get();
            $present = $todayAttendances->whereNotNull('check_in_at');
            $late = $present->filter(fn ($a) => $a->late_minutes > 0 && $a->late_level !== 'green');

            $leaveToday = LeaveRequest::where('status', 'approved')
                ->whereDate('start_date', '<=', $today)
                ->whereDate('end_date', '>=', $today)
                ->selectRaw('type, count(*) as total')
                ->groupBy('type')
                ->pluck('total', 'type');
            $onLeave = (int) $leaveToday->sum();

            // Tren: hanya hari kerja, agar akhir pekan & tanggal merah tidak terbaca sebagai nol.
            $from = $now->copy()->subDays(29)->toDateString();
            $trendRaw = DB::table('attendances')
                ->whereBetween('date', [$from, $today])
                ->whereNotNull('check_in_at')
                ->selectRaw('DATE(date) as d, COUNT(*) as total')
                ->groupBy('d')
                ->pluck('total', 'd');
            $trend = [];
            for ($i = 29; $i >= 0; $i--) {
                $day = $now->copy()->subDays($i);
                if ($schedule->isWorkday($day)) {
                    $trend[] = ['date' => $day->toDateString(), 'total' => (int) ($trendRaw[$day->toDateString()] ?? 0)];
                }
            }

            $presentByDept = DB::table('attendances')
                ->join('employees', 'employees.id', '=', 'attendances.employee_id')
                ->whereDate('attendances.date', $today)
                ->whereNotNull('attendances.check_in_at')
                ->selectRaw('employees.department_id as id, COUNT(*) as total')
                ->groupBy('employees.department_id')
                ->pluck('total', 'id');
            $perDepartment = Department::withCount(['employees' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('name')
                ->get()
                ->map(fn (Department $d) => [
                    'name' => $d->name,
                    'present' => (int) ($presentByDept[$d->id] ?? 0),
                    'total' => $d->employees_count,
                ])
                ->all();

            $presentByLocation = DB::table('attendances')
                ->whereDate('date', $today)
                ->whereNotNull('check_in_at')
                ->selectRaw('location_id as id, COUNT(*) as total')
                ->groupBy('location_id')
                ->pluck('total', 'id');
            $perLocation = WorkLocation::withCount(['employees' => fn ($q) => $q->where('is_active', true)])
                ->orderBy('name')
                ->get()
                ->map(fn (WorkLocation $l) => [
                    'name' => $l->name,
                    'present' => (int) ($presentByLocation[$l->id] ?? 0),
                    'total' => $l->employees_count,
                ])
                ->all();

            $activities = AuditLog::with('actor:id,name')
                ->latest()
                ->limit(6)
                ->get()
                ->map(fn (AuditLog $log) => [
                    'actor' => $log->actor?->name ?? 'Sistem',
                    'summary' => $log->summary(),
                    'created_at' => $log->created_at?->toIso8601String(),
                ])
                ->all();

            return [
                'isWorkday' => $schedule->isWorkday($now),
                'holiday' => Holiday::whereDate('date', $today)->value('name'),
                'active' => $activeEmployees,
                'hadir' => $present->count(),
                'telat' => $late->count(),
                'leave' => $onLeave,
                'leaveTypes' => ['cuti' => (int) ($leaveToday['cuti'] ?? 0), 'sakit' => (int) ($leaveToday['sakit'] ?? 0),
                    'izin' => (int) ($leaveToday['izin'] ?? 0), 'dinas' => (int) ($leaveToday['dinas'] ?? 0)],
                'belum' => max(0, $activeEmployees - $present->count() - $onLeave),
                'pending' => [
                    'attendance_approval' => Attendance::where('approval_status', 'pending')->where('is_backup_device', true)->count(),
                    'leave_requests' => LeaveRequest::where('status', 'pending')
                        ->whereHas('employee.user', fn ($u) => $u->where('role', 'manager_department'))->count(),
                    'attendance_corrections' => AttendanceCorrection::where('status', 'pending')
                        ->whereHas('employee.user', fn ($u) => $u->where('role', 'manager_department'))->count(),
                    'review' => Attendance::where(fn ($q) => $q->where('review_flag', true)->orWhere('time_trust', 'suspect'))
                        ->whereNull('review_status')->count(),
                ],
                'trend' => $trend,
                'perDepartment' => $perDepartment,
                'perLocation' => $perLocation,
                'activities' => $activities,
            ];
        });

        return view('dashboard', ['data' => $data, 'now' => $now]);
    }
}
