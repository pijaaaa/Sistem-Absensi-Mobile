<?php

namespace Tests\Feature\Api;

use App\Models\Attendance;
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

class AttendanceCorrectionTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    private Department $deptA;

    private Department $deptB;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        // Rabu 21 Okt 2026, 10:00 WIB.
        Carbon::setTestNow(Carbon::create(2026, 10, 21, 10, 0, 0, 'Asia/Jakarta'));
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);

        $this->deptA = Department::create(['name' => 'A']);
        $this->deptB = Department::create(['name' => 'B']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function checkedInOnly(User $user, string $date = '2026-10-20'): Attendance
    {
        return Attendance::create([
            'employee_id' => $user->employee->id,
            'date' => $date,
            'check_in_at' => Carbon::parse("$date 08:02", 'Asia/Jakarta'),
            'late_minutes' => 2,
            'late_level' => 'green',
        ]);
    }

    private function submit(User $user, array $data)
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/attendance-corrections', $data + [
            'date' => '2026-10-20', 'type' => 'check_out', 'time' => '17:05', 'reason' => 'Lupa absen pulang',
        ]);
    }

    public function test_forgotten_check_out_is_applied_after_manager_approval(): void
    {
        $karyawan = $this->makeEmployeeUser('karyawan', $this->deptA);
        $manager = $this->makeEmployeeUser('manager_department', $this->deptA);
        $attendance = $this->checkedInOnly($karyawan);

        $id = $this->submit($karyawan, [])->assertCreated()->json('data.id');
        $this->submit($karyawan, [])->assertStatus(422); // duplikat pending

        $this->actingAs($manager, 'sanctum')->getJson('/api/attendance-correction-approval')
            ->assertOk()->assertJsonPath('data.0.employee', $karyawan->name);

        $this->actingAs($manager, 'sanctum')->postJson("/api/attendance-correction-approval/$id/approve")
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertSame('17:05', $attendance->fresh()->check_out_at->format('H:i'));
        $this->assertDatabaseHas('notifications', ['user_id' => $karyawan->id]);

        $this->actingAs($karyawan, 'sanctum')->getJson('/api/attendance-corrections')
            ->assertJsonPath('data.0.status', 'approved')
            ->assertJsonPath('data.0.approver_name', $manager->name);
    }

    public function test_forgotten_check_in_creates_attendance_with_lateness(): void
    {
        $karyawan = $this->makeEmployeeUser('karyawan', $this->deptA);
        $manager = $this->makeEmployeeUser('manager_department', $this->deptA);

        $id = $this->submit($karyawan, ['type' => 'check_in', 'time' => '08:40'])->assertCreated()->json('data.id');
        $this->actingAs($manager, 'sanctum')->postJson("/api/attendance-correction-approval/$id/approve")->assertOk();

        $attendance = $karyawan->employee->attendances()->whereDate('date', '2026-10-20')->first();
        $this->assertNotNull($attendance->check_in_at);
        $this->assertSame(40, $attendance->late_minutes);
    }

    public function test_invalid_requests_are_rejected(): void
    {
        $karyawan = $this->makeEmployeeUser('karyawan', $this->deptA);

        $this->submit($karyawan, [])->assertStatus(422); // belum absen masuk
        $this->checkedInOnly($karyawan);
        $this->submit($karyawan, ['time' => '07:00'])->assertStatus(422); // sebelum jam masuk
        $this->submit($karyawan, ['date' => '2026-10-21', 'time' => '17:00'])->assertStatus(422); // masa depan
        $this->submit($karyawan, ['date' => '2026-10-18', 'type' => 'check_in', 'time' => '08:00'])->assertStatus(422); // Minggu
        $this->submit($karyawan, ['type' => 'check_in', 'time' => '08:00'])->assertStatus(422); // sudah masuk
    }

    public function test_only_same_department_manager_can_decide_and_reject_needs_reason(): void
    {
        $karyawan = $this->makeEmployeeUser('karyawan', $this->deptA);
        $manager = $this->makeEmployeeUser('manager_department', $this->deptA);
        $otherManager = $this->makeEmployeeUser('manager_department', $this->deptB);
        $this->checkedInOnly($karyawan);
        $id = $this->submit($karyawan, [])->json('data.id');

        $this->actingAs($otherManager, 'sanctum')->postJson("/api/attendance-correction-approval/$id/approve")->assertForbidden();
        $this->actingAs($otherManager, 'sanctum')->getJson('/api/attendance-correction-approval')->assertJsonCount(0, 'data');

        $this->actingAs($manager, 'sanctum')->postJson("/api/attendance-correction-approval/$id/reject")->assertStatus(422);
        $this->actingAs($manager, 'sanctum')->postJson("/api/attendance-correction-approval/$id/reject", ['reason' => 'Tidak ada bukti'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->actingAs($karyawan, 'sanctum')->getJson('/api/attendance-corrections')
            ->assertJsonPath('data.0.rejection_reason', 'Tidak ada bukti');
    }

    public function test_check_out_correction_after_afternoon_check_in(): void
    {
        // Jam absen disimpan sebagai jam dinding WIB; jangan terbanding sebagai UTC.
        $karyawan = $this->makeEmployeeUser('karyawan', $this->deptA);
        Attendance::create([
            'employee_id' => $karyawan->employee->id,
            'date' => '2026-10-20',
            'check_in_at' => Carbon::parse('2026-10-20 15:08', 'Asia/Jakarta'),
        ]);

        $this->submit($karyawan, ['time' => '15:00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('time'); // sebelum jam masuk
        $this->submit($karyawan, ['time' => '17:00'])->assertCreated();
    }
}
