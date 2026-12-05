<?php

namespace Tests\Feature\Audit;

use App\Models\Department;
use App\Models\Notification;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * QA C-1: notifications.dedupe_key is globally UNIQUE, but sendMany() reuses one
 * key for every approver. Two approvers => second insert violates the index => 500.
 */
class DedupeKeyCollisionTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
    }

    private function izin(): array
    {
        $day = now('Asia/Jakarta')->addDays(7)->toDateString();

        return ['type' => 'izin', 'start_date' => $day, 'end_date' => $day, 'reason' => 'urusan keluarga'];
    }

    public function test_manager_leave_request_with_two_hr_users_notifies_both(): void
    {
        $hr1 = $this->makeUser('hr');
        $hr2 = $this->makeUser('hr');
        $manager = $this->makeEmployeeUser('manager_department');

        $this->actingAs($manager, 'sanctum')->postJson('/api/leave-requests', $this->izin())
            ->assertCreated();

        $this->assertSame(1, Notification::where('user_id', $hr1->id)->count());
        $this->assertSame(1, Notification::where('user_id', $hr2->id)->count());
    }

    public function test_karyawan_leave_request_with_former_inactive_manager_in_department(): void
    {
        $dept = Department::create(['name' => 'Dept QaC']);
        $this->makeEmployeeUser('manager_department', $dept, ['is_active' => false]); // mantan manager
        $active = $this->makeEmployeeUser('manager_department', $dept);
        $karyawan = $this->makeEmployeeUser('karyawan', $dept);

        $this->actingAs($karyawan, 'sanctum')->postJson('/api/leave-requests', $this->izin())
            ->assertCreated();

        $this->assertSame(1, Notification::where('user_id', $active->id)->count());
    }
}
