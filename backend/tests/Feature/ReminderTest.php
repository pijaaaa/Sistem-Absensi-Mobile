<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\Notification;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function summariesSent(): int
    {
        return Notification::where('data_json->type', 'team_daily_summary')->count();
    }

    public function test_manager_summary_counts_absent_staff_on_workday(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 9, 1, 0, 'Asia/Jakarta')); // Senin
        $dept = Department::create(['name' => 'A']);
        $this->makeEmployeeUser('manager_department', $dept);
        $this->makeEmployeeUser('karyawan', $dept);

        $this->artisan('notifications:send-reminders')->assertSuccessful();

        $this->assertSame(1, $this->summariesSent());
    }

    public function test_no_manager_summary_on_weekend(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 24, 9, 1, 0, 'Asia/Jakarta')); // Sabtu
        $dept = Department::create(['name' => 'A']);
        $this->makeEmployeeUser('manager_department', $dept);
        $this->makeEmployeeUser('karyawan', $dept);

        $this->artisan('notifications:send-reminders')->assertSuccessful();

        $this->assertSame(0, $this->summariesSent());
    }

    public function test_staff_on_leave_not_counted_as_absent(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 9, 1, 0, 'Asia/Jakarta'));
        $dept = Department::create(['name' => 'A']);
        $manager = $this->makeEmployeeUser('manager_department', $dept);
        $karyawan = $this->makeEmployeeUser('karyawan', $dept);
        foreach ([$manager, $karyawan] as $user) {
            LeaveRequest::create(['employee_id' => $user->employee->id, 'type' => 'cuti', 'start_date' => '2026-10-19', 'end_date' => '2026-10-19', 'status' => 'approved']);
        }

        $this->artisan('notifications:send-reminders')->assertSuccessful();

        $this->assertSame(0, $this->summariesSent());
    }
}
