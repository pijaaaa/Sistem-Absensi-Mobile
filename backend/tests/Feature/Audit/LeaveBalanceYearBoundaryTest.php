<?php

namespace Tests\Feature\Audit;

use App\Models\Department;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/** QaB-5: /leave-balance memakai now()->year (UTC); 1 Jan 00:00-07:00 WIB masih tampil tahun lalu. */
class LeaveBalanceYearBoundaryTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_balance_uses_schedule_timezone_year(): void
    {
        Carbon::setTestNow(Carbon::create(2027, 1, 1, 6, 0, 0, 'Asia/Jakarta')); // = 2026-12-31 23:00 UTC
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        $user = $this->makeEmployeeUser('karyawan', Department::create(['name' => 'A']));

        $this->actingAs($user, 'sanctum')->getJson('/api/leave-balance')
            ->assertOk()->assertJsonPath('data.year', 2027);
    }
}
