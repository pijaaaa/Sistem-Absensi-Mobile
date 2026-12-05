<?php

namespace Tests\Feature\Audit;

use App\Models\Department;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/** QaB-2: hari pendaftaran dihitung alfa di app, padahal MarkAbsentees melewatinya. */
class SummaryJoinDayAlfaTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_join_day_is_not_alfa_in_app_like_mark_absentees(): void
    {
        // Karyawan didaftarkan Selasa 1 Des 2026 pukul 17:00 WIB.
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 17, 0, 0, 'Asia/Jakarta'));
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        $user = $this->makeEmployeeUser('karyawan', Department::create(['name' => 'A']));

        // Rabu 2 Des 01:00 WIB: cron menandai alfa untuk 1 Des -> dilewati (hari pendaftaran).
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 1, 0, 0, 'Asia/Jakarta'));
        Artisan::call('app:mark-absentees');
        $this->assertSame(0, $user->employee->attendances()->where('is_absent', true)->count());

        // Rabu 2 Des 10:00 WIB (sebelum jam pulang): belum ada hari alfa yang sah.
        Carbon::setTestNow(Carbon::create(2026, 12, 2, 10, 0, 0, 'Asia/Jakarta'));
        $data = $this->actingAs($user, 'sanctum')
            ->getJson('/api/attendance/summary?year=2026&month=12')->assertOk()->json('data');

        $this->assertSame('kosong', collect($data['calendar'])->firstWhere('date', '2026-12-01')['status']);
        $this->assertSame(0, $data['alfa']);
    }
}
