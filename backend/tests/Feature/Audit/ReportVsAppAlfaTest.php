<?php

namespace Tests\Feature\Audit;

use App\Models\Attendance;
use App\Models\Department;
use App\Services\ReportService;
use App\Services\SummaryService;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/** QaB-4: absen device cadangan yang ditolak = alfa di app, tapi tidak dihitung apa pun di rekap web. */
class ReportVsAppAlfaTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_rejected_backup_attendance_counted_same_in_app_and_report(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 2, 9, 0, 0, 'Asia/Jakarta'));
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        $employee = $this->makeEmployeeUser('karyawan', Department::create(['name' => 'A']))->employee;

        Carbon::setTestNow(Carbon::create(2026, 12, 3, 10, 0, 0, 'Asia/Jakarta'));
        Attendance::create(['employee_id' => $employee->id, 'date' => '2026-12-01', 'check_in_at' => '2026-12-01 08:00:00',
            'late_minutes' => 0, 'late_level' => 'green', 'is_backup_device' => true, 'approval_status' => 'rejected']);
        Attendance::create(['employee_id' => $employee->id, 'date' => '2026-12-02', 'is_absent' => true]);

        $app = app(SummaryService::class)->monthly($employee, 2026, 12);
        $web = app(ReportService::class)->all(['from' => '2026-12-01', 'to' => '2026-12-02'])
            ->firstWhere('id', $employee->id)->stats;

        $this->assertSame(0, $web['hadir']);
        $this->assertSame($app['alfa'], $web['alfa'], "app alfa={$app['alfa']} vs web alfa={$web['alfa']}");
    }
}
