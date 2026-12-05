<?php

namespace Tests\Feature\Commands;

use App\Models\Attendance;
use App\Models\Department;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/** Kasus tepi penandaan alfa otomatis: tanggal merah baru & karyawan baru. */
class MarkAbsenteesEdgeCasesTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Carbon::setTestNow(Carbon::create(2026, 10, 20, 7, 0, 0, 'Asia/Jakarta')); // Selasa
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
    }

    public function test_holiday_added_after_cache_warm_is_respected(): void
    {
        $karyawan = $this->makeEmployeeUser('karyawan', Department::create(['name' => 'A']));
        $karyawan->employee->forceFill(['created_at' => '2026-10-01'])->save();

        // Cache libur terisi (mis. oleh request/job sebelumnya hari itu).
        app(\App\Services\ScheduleService::class)->isWorkday(Carbon::parse('2026-10-19', 'Asia/Jakarta'));

        // Admin menambahkan Senin 19 Okt sebagai tanggal merah lewat web.
        $this->actingAs($this->makeUser('superadmin'))
            ->post('/holidays', ['date' => '2026-10-19', 'name' => 'Cuti bersama'])->assertRedirect();

        $this->artisan('app:mark-absentees')->assertSuccessful(); // menandai kemarin (19 Okt)

        $alfa = Attendance::where('employee_id', $karyawan->employee->id)->where('is_absent', true)->count();
        $this->assertSame(0, $alfa, 'Karyawan ditandai alfa di tanggal merah yang baru ditambahkan');
    }

    public function test_employee_created_today_not_marked_alfa_for_yesterday(): void
    {
        // Karyawan baru dibuat Senin 19 Okt sore; job besok paginya menandai 19 Okt.
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 15, 0, 0, 'Asia/Jakarta'));
        $baru = $this->makeEmployeeUser('karyawan', Department::create(['name' => 'B']));
        Carbon::setTestNow(Carbon::create(2026, 10, 20, 7, 0, 0, 'Asia/Jakarta'));

        $this->artisan('app:mark-absentees')->assertSuccessful();

        $alfa = Attendance::where('employee_id', $baru->employee->id)->where('is_absent', true)->count();
        $this->assertSame(0, $alfa, 'Karyawan baru ditandai alfa pada hari ia didaftarkan');
    }
}
