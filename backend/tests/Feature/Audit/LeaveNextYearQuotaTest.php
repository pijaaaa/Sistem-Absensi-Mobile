<?php

namespace Tests\Feature\Audit;

use App\Models\Department;
use App\Models\LeaveBalance;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/** QaB-3: cuti tahun depan dicek ke saldo tahun berjalan, padahal approve memotong saldo tahun start_date. */
class LeaveNextYearQuotaTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_next_year_cuti_checked_against_next_year_quota(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta')); // Senin
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        $user = $this->makeEmployeeUser('karyawan', Department::create(['name' => 'A']));
        $eid = $user->employee->id;

        LeaveBalance::create(['employee_id' => $eid, 'year' => 2026, 'quota' => 12, 'used' => 12]);
        LeaveBalance::create(['employee_id' => $eid, 'year' => 2027, 'quota' => 12, 'used' => 0]);

        // Senin-Selasa 4-5 Jan 2027: jatah 2027 masih 12 hari.
        $this->actingAs($user, 'sanctum')->postJson('/api/leave-requests', [
            'type' => 'cuti', 'start_date' => '2027-01-04', 'end_date' => '2027-01-05',
        ])->assertCreated();
    }
}
