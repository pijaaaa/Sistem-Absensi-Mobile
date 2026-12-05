<?php

namespace Tests\Feature\Audit;

use App\Models\Department;
use App\Models\Device;
use App\Models\FaceTemplate;
use App\Models\LatenessRule;
use App\Models\User;
use App\Models\WorkLocation;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * QA partition A (attendance-core) repros for online check-in.
 */
class AttendanceOnlineTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 8, 3, 0, 'Asia/Jakarta')); // Monday 08:03
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(): User
    {
        $loc = WorkLocation::create(['name' => 'Kantor QA', 'mode' => 'point', 'lat' => -6.2, 'lng' => 106.8, 'radius_m' => 200]);
        $user = $this->makeEmployeeUser('karyawan', Department::create(['name' => 'QA']));
        $user->employee->update(['work_location_id' => $loc->id]);
        FaceTemplate::create(['employee_id' => $user->employee->id, 'embedding' => array_fill(0, 128, 0.1), 'model_version' => 'sface-2021dec+yunet-2023mar']);
        Device::create(['employee_id' => $user->employee->id, 'device_uid' => 'dev-A', 'type' => 'primary', 'status' => 'active', 'registered_at' => now()]);

        return $user->fresh('employee');
    }

    private function fakeVerifyMatch(): void
    {
        Http::fake(['*/verify' => Http::response([
            'model_version' => 'sface-2021dec+yunet-2023mar', 'score' => 0.9, 'threshold' => 0.363, 'match' => true,
        ], 200)]);
    }

    private function checkIn(User $user)
    {
        return $this->actingAs($user, 'sanctum')->post('/api/attendance/check-in', [
            'lat' => -6.2, 'lng' => 106.8, 'device_uid' => 'dev-A',
            'photo' => UploadedFile::fake()->image('face.jpg'), 'face_score_local' => 0.95,
        ], ['Accept' => 'application/json']);
    }

    /** Admin marks the 0-5 min tier "not counted late" with a non-green colour: 08:03 must be tepat_waktu. */
    public function test_is_counted_late_flag_is_honoured(): void
    {
        $this->fakeVerifyMatch();
        LatenessRule::where('from_minute', 0)->update(['color' => 'yellow', 'is_counted_late' => false]);
        $user = $this->employee();

        $this->checkIn($user)->assertOk()->assertJsonPath('data.status', 'tepat_waktu');
    }

    /** Two concurrent check-ins: the loser should get 422 "Sudah absen", not a 500 unique-constraint error. */
    public function test_concurrent_double_check_in_returns_422_not_500(): void
    {
        $this->fakeVerifyMatch();
        $user = $this->employee();
        $employeeId = $user->employee->id;
        $injected = false;

        // Simulate the parallel request winning the race right after our exists() check.
        DB::listen(function ($query) use (&$injected, $employeeId) {
            if (! $injected && str_contains($query->sql, 'exists') && str_contains($query->sql, 'attendances')) {
                $injected = true;
                DB::table('attendances')->insert([
                    'employee_id' => $employeeId, 'date' => '2026-10-19', 'check_in_at' => '2026-10-19 08:02:59',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $this->checkIn($user)->assertStatus(422);
    }

    /** Face-service unreachable (connection refused/timeout) should map to the 502 face_service_error contract. */
    public function test_face_service_unreachable_returns_502_not_500(): void
    {
        Http::fake(['*/verify' => Http::failedConnection()]);
        $user = $this->employee();

        $this->checkIn($user)->assertStatus(502);
    }
}
