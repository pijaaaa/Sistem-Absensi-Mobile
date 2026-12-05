<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceMonitoringController extends Controller
{
    /** Status tampilan → [label, warna badge]. Urutan = urutan ringkasan di atas halaman. */
    public const STATUSES = [
        'hadir' => ['Hadir', 'green'],
        'telat' => ['Telat', 'yellow'],
        'menunggu' => ['Menunggu approval', 'blue'],
        'izin' => ['Cuti, izin, sakit, dinas', 'blue'],
        'belum' => ['Belum absen', 'red'],
        'alfa' => ['Alfa', 'red'],
        'ditolak' => ['Ditolak', 'red'],
        'libur' => ['Libur', 'gray'],
    ];

    public function index(Request $request, ScheduleService $schedule): View
    {
        $tz = config('app.schedule_timezone');
        $today = Carbon::now($tz)->toDateString();
        $day = rescue(fn () => Carbon::parse($request->input('date', $today), $tz), Carbon::now($tz), false)->startOfDay();
        $date = $day->toDateString();
        $departmentId = $request->integer('department_id') ?: null;

        $employees = Employee::with('department')
            ->where('is_active', true)
            ->when($departmentId, fn ($query) => $query->where('department_id', $departmentId))
            ->orderBy('name')
            ->get();
        $attendances = Attendance::onDate($date)->whereIn('employee_id', $employees->pluck('id'))->get()->keyBy('employee_id');
        $leaves = LeaveRequest::where('status', 'approved')
            ->whereIn('employee_id', $employees->pluck('id'))
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->get()
            ->keyBy('employee_id');
        $isWorkday = $schedule->isWorkday($day);

        $rows = $employees->map(function (Employee $employee) use ($attendances, $leaves, $isWorkday, $date, $today) {
            $att = $attendances->get($employee->id);
            $leave = $leaves->get($employee->id);
            [$status, $note] = match (true) {
                $att?->check_in_at && $att->approval_status === 'pending' => ['menunggu', 'Perangkat cadangan'],
                $att?->check_in_at && ($att->approval_status === 'rejected' || $att->review_status === 'invalid') => ['ditolak', null],
                $att?->check_in_at && $att->late_minutes > 0 && $att->late_level !== 'green' => ['telat', "Telat {$att->late_minutes} menit"],
                (bool) $att?->check_in_at => ['hadir', $att->late_minutes > 0 ? "Toleransi {$att->late_minutes} menit" : null],
                (bool) $att?->is_absent => ['alfa', null],
                $leave !== null => ['izin', ucfirst($leave->type)],
                ! $isWorkday => ['libur', null],
                default => ['belum', $date > $today ? 'Belum tiba' : ($date < $today ? 'Tidak ada catatan absen' : null)],
            };

            return [
                'id' => $employee->id,
                'name' => $employee->name,
                'nip' => $employee->nip,
                'department' => $employee->department?->name ?? 'Tanpa departemen',
                'status' => $status,
                'note' => $note,
                // Jam absen = jam dinding zona jadwal (lihat Attendance::wallClockIso).
                'in' => $att?->check_in_at?->format('H:i'),
                'out' => $att?->check_out_at?->format('H:i'),
                'offline' => (bool) $att?->is_offline,
                'dinas' => (bool) $att?->is_dinas,
            ];
        });

        return view('attendance-monitoring.index', [
            'day' => $day,
            'today' => $today,
            'isWorkday' => $isWorkday,
            'holiday' => Holiday::whereDate('date', $date)->value('name'),
            'rows' => $rows,
            'counts' => $rows->countBy('status'),
            'groups' => $rows->groupBy('department')->sortKeys(),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'departmentId' => $departmentId,
        ]);
    }
}
