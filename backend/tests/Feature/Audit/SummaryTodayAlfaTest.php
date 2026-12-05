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

/** QaB-1: setelah jam pulang, hari ini tampil 'alfa' di kalender tapi tidak dihitung di total alfa. */
class SummaryTodayAlfaTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_today_after_end_time_counted_in_alfa_total(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 11, 2, 9, 0, 0, 'Asia/Jakarta'));
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        $user = $this->makeEmployeeUser('karyawan', Department::create(['name' => 'A']));

        // Kamis 3 Des 2026 18:00 WIB (jam pulang 17:00); 1-3 Des hari kerja tanpa absen.
        Carbon::setTestNow(Carbon::create(2026, 12, 3, 18, 0, 0, 'Asia/Jakarta'));

        $data = $this->actingAs($user, 'sanctum')
            ->getJson('/api/attendance/summary?year=2026&month=12')->assertOk()->json('data');

        $today = collect($data['calendar'])->firstWhere('date', '2026-12-03');
        $this->assertSame('alfa', $today['status']);
        $calendarAlfa = collect($data['calendar'])->where('status', 'alfa')->count();
        $this->assertSame($calendarAlfa, $data['alfa'], 'alfa total disagrees with calendar');
        $this->assertSame(3, $data['alfa']);
    }
}
