<?php

namespace Tests\Feature\Audit;

use App\Models\Department;
use App\Models\Notification;
use App\Services\AttendanceReminderService;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * QA C-4: sendManagerSummaryIfDue() selects every manager_department user without
 * is_active filter => deactivated managers keep getting the team summary.
 */
class InactiveManagerSummaryTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_deactivated_manager_gets_no_team_summary(): void
    {
        Queue::fake();
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 9, 1, 0, 'Asia/Jakarta')); // Senin
        $dept = Department::create(['name' => 'Dept QaC4']);
        $former = $this->makeEmployeeUser('manager_department', $dept, ['is_active' => false]);
        $this->makeEmployeeUser('karyawan', $dept); // belum absen

        app(AttendanceReminderService::class)->sendDue();

        $this->assertSame(0, Notification::where('user_id', $former->id)->count());
    }
}
