<?php

namespace Tests\Feature\Web;

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Department;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AttendanceCorrectionWebTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Carbon::setTestNow(Carbon::create(2026, 10, 21, 10, 0, 0, 'Asia/Jakarta'));
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pendingCheckOut(User $user): AttendanceCorrection
    {
        Attendance::create([
            'employee_id' => $user->employee->id, 'date' => '2026-10-20',
            'check_in_at' => Carbon::parse('2026-10-20 08:00', 'Asia/Jakarta'),
        ]);

        return AttendanceCorrection::create([
            'employee_id' => $user->employee->id, 'date' => '2026-10-20', 'type' => 'check_out',
            'time' => '17:10', 'reason' => 'Lupa absen pulang', 'status' => 'pending',
        ]);
    }

    public function test_hr_approves_manager_correction_on_web(): void
    {
        $hr = $this->makeEmployeeUser('hr', Department::create(['name' => 'HR']));
        $manager = $this->makeEmployeeUser('manager_department', Department::create(['name' => 'A']));
        $correction = $this->pendingCheckOut($manager);

        $this->actingAs($hr)->get('/attendance-corrections')->assertOk()->assertSee($manager->name);
        $this->actingAs($hr)->post("/attendance-corrections/{$correction->id}/approve")->assertRedirect();

        $this->assertSame('approved', $correction->fresh()->status);
        $this->assertSame('17:10', $manager->employee->attendances()->first()->check_out_at->format('H:i'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance_correction.approved']);
    }

    public function test_karyawan_correction_is_not_decided_on_web_and_reject_needs_reason(): void
    {
        $hr = $this->makeEmployeeUser('hr', Department::create(['name' => 'HR']));
        $karyawan = $this->makeEmployeeUser('karyawan', Department::create(['name' => 'A']));
        $manager = $this->makeEmployeeUser('manager_department', Department::create(['name' => 'B']));

        $this->actingAs($hr)->post('/attendance-corrections/'.$this->pendingCheckOut($karyawan)->id.'/approve')->assertForbidden();

        $managerCorrection = $this->pendingCheckOut($manager);
        $this->actingAs($hr)->post("/attendance-corrections/{$managerCorrection->id}/reject")->assertSessionHasErrors('rejection_reason');
        $this->actingAs($hr)->post("/attendance-corrections/{$managerCorrection->id}/reject", ['rejection_reason' => 'Tidak sesuai CCTV'])->assertRedirect();
        $this->assertSame('rejected', $managerCorrection->fresh()->status);
    }
}
