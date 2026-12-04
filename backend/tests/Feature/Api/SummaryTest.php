<?php

namespace Tests\Feature\Api;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\LeaveRequest;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SummaryTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    private Department $deptA;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 8, 0, 0, 'Asia/Jakarta'));
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        $this->deptA = Department::create(['name' => 'A']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_self_summary_counts(): void
    {
        $user = $this->makeEmployeeUser('karyawan', $this->deptA);
        $eid = $user->employee->id;

        Attendance::create(['employee_id' => $eid, 'date' => '2026-10-19', 'check_in_at' => now(), 'late_minutes' => 0, 'late_level' => 'green']);
        Attendance::create(['employee_id' => $eid, 'date' => '2026-10-20', 'check_in_at' => now(), 'late_minutes' => 12, 'late_level' => 'yellow']);
        Attendance::create(['employee_id' => $eid, 'date' => '2026-10-21', 'is_absent' => true]);
        LeaveRequest::create(['employee_id' => $eid, 'type' => 'sakit', 'start_date' => '2026-10-22', 'end_date' => '2026-10-22', 'status' => 'approved']);

        $data = $this->actingAs($user, 'sanctum')
            ->getJson('/api/attendance/summary?year=2026&month=10')
            ->assertOk()
            ->json('data');

        $this->assertSame(2, $data['hadir']);
        $this->assertSame(1, $data['telat']['kuning']);
        $this->assertSame(1, $data['alfa']);
        $this->assertSame(1, $data['sakit']);
        $this->assertIsArray($data['calendar']);
        $this->assertNotEmpty($data['calendar']);
        $this->assertSame(12, $data['total_menit_telat']);
    }

    public function test_team_stats_for_manager(): void
    {
        $manager = $this->makeEmployeeUser('manager_department', $this->deptA);
        $karyawanA = $this->makeEmployeeUser('karyawan', $this->deptA);
        $karyawanB = $this->makeEmployeeUser('karyawan', $this->deptA);

        Attendance::create([
            'employee_id' => $karyawanA->employee->id,
            'date' => now()->toDateString(), 'check_in_at' => now(),
            'late_minutes' => 20, 'late_level' => 'red',
        ]);

        $data = $this->actingAs($manager, 'sanctum')->getJson('/api/team-stats')->assertOk()->json('data');

        $this->assertSame(2, $data['total_karyawan']);
        $this->assertSame(1, $data['hadir']);
        $this->assertSame(1, $data['telat']);
        $this->assertSame(1, $data['belum_absen']);
    }

    public function test_manager_other_department_excluded_from_team_stats(): void
    {
        $managerA = $this->makeEmployeeUser('manager_department', $this->deptA);
        $deptB = Department::create(['name' => 'B']);
        $karyawanB = $this->makeEmployeeUser('karyawan', $deptB);

        Attendance::create([
            'employee_id' => $karyawanB->employee->id,
            'date' => now()->toDateString(), 'check_in_at' => now(),
        ]);

        $data = $this->actingAs($managerA, 'sanctum')->getJson('/api/team-stats')->json('data');

        $this->assertSame(0, $data['total_karyawan']); // dept B tidak ikut tim dept A
    }

    public function test_rejected_and_invalid_attendance_not_counted_and_leave_clipped_to_month(): void
    {
        $user = $this->makeEmployeeUser('karyawan', $this->deptA);
        $eid = $user->employee->id;

        Attendance::create(['employee_id' => $eid, 'date' => '2026-10-19', 'check_in_at' => now(), 'approval_status' => 'rejected']);
        Attendance::create(['employee_id' => $eid, 'date' => '2026-10-20', 'check_in_at' => now(), 'review_status' => 'invalid']);
        Attendance::create(['employee_id' => $eid, 'date' => '2026-10-21', 'check_in_at' => now()]);
        // Cuti lintas bulan: Kamis 29 Okt – Selasa 3 Nov → di Oktober 2 hari kerja (29, 30).
        LeaveRequest::create(['employee_id' => $eid, 'type' => 'cuti', 'start_date' => '2026-10-29', 'end_date' => '2026-11-03', 'status' => 'approved']);

        $oct = $this->actingAs($user, 'sanctum')->getJson('/api/attendance/summary?year=2026&month=10')->assertOk()->json('data');
        $this->assertSame(1, $oct['hadir']);
        $this->assertSame(2, $oct['cuti']);

        // November: 2 (Sen) & 3 (Sel) = 2 hari kerja, bukan 0.
        $nov = $this->actingAs($user, 'sanctum')->getJson('/api/attendance/summary?year=2026&month=11')->assertOk()->json('data');
        $this->assertSame(2, $nov['cuti']);
    }

    public function test_calendar_carries_lateness_and_logs_limit(): void
    {
        $user = $this->makeEmployeeUser('karyawan', $this->deptA);
        $eid = $user->employee->id;
        foreach (range(1, 12) as $d) {
            Attendance::create(['employee_id' => $eid, 'date' => sprintf('2026-10-%02d', $d), 'check_in_at' => now(), 'late_minutes' => 30, 'late_level' => 'red']);
        }

        $calendar = $this->actingAs($user, 'sanctum')->getJson('/api/attendance/summary?year=2026&month=10')->json('data.calendar');
        $day = collect($calendar)->firstWhere('date', '2026-10-01');
        $this->assertSame(30, $day['late_minutes']);
        $this->assertSame('red', $day['late_level']);

        $logs = fn (string $q) => count($this->actingAs($user, 'sanctum')->getJson('/api/attendance/logs'.$q)->assertOk()->json('data'));
        $this->assertSame(10, $logs(''));        // default: 10 hari terakhir (check-in saja di sini)
        $this->assertSame(12, $logs('?limit=50'));
        $this->actingAs($user, 'sanctum')->getJson('/api/attendance/logs?limit=0')->assertStatus(422);
    }

    public function test_logs_type_follows_late_level(): void
    {
        $user = $this->makeEmployeeUser('karyawan', $this->deptA);
        $eid = $user->employee->id;
        Attendance::create(['employee_id' => $eid, 'date' => '2026-10-15', 'check_in_at' => now(), 'late_minutes' => 3, 'late_level' => 'green']);
        Attendance::create(['employee_id' => $eid, 'date' => '2026-10-16', 'check_in_at' => now(), 'late_minutes' => 12, 'late_level' => 'yellow']);
        Attendance::create(['employee_id' => $eid, 'date' => '2026-10-17', 'check_in_at' => now(), 'late_minutes' => 90, 'late_level' => 'red']);

        $types = collect($this->actingAs($user, 'sanctum')->getJson('/api/attendance/logs')->json('data'))->pluck('type')->all();

        $this->assertSame(['lateRed', 'lateYellow', 'present'], $types);
    }
}
