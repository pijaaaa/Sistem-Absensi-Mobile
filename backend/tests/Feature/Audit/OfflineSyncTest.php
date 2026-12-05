<?php

namespace Tests\Feature\Audit;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Device;
use App\Models\FaceTemplate;
use App\Models\User;
use App\Models\WorkLocation;
use Carbon\Carbon;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * QA partition A (attendance-core) repros for OfflineSyncService.
 */
class OfflineSyncTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    private WorkLocation $location;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, ScheduleSeeder::class]);
        $this->location = WorkLocation::create([
            'name' => 'Kantor QA', 'mode' => 'point', 'lat' => -6.2, 'lng' => 106.8, 'radius_m' => 200,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employee(): User
    {
        $user = $this->makeEmployeeUser('karyawan', Department::create(['name' => 'QA']));
        $user->employee->update(['work_location_id' => $this->location->id]);
        FaceTemplate::create([
            'employee_id' => $user->employee->id,
            'embedding' => array_fill(0, 128, 0.1),
            'model_version' => 'sface-2021dec+yunet-2023mar',
        ]);
        Device::create(['employee_id' => $user->employee->id, 'device_uid' => 'dev-A', 'type' => 'primary', 'status' => 'active', 'registered_at' => now()]);
        Device::create(['employee_id' => $user->employee->id, 'device_uid' => 'dev-B', 'type' => 'backup', 'status' => 'active', 'registered_at' => now()]);

        return $user->fresh('employee');
    }

    private function fakeVerifyMatch(): void
    {
        Http::fake(['*/verify' => Http::response([
            'model_version' => 'sface-2021dec+yunet-2023mar', 'score' => 0.9, 'threshold' => 0.363, 'match' => true,
        ], 200)]);
    }

    /** Sync a single item that happened exactly at the anchor (= "now"). */
    private function syncAtNow(User $user, string $type, string $uid = 'dev-A')
    {
        $serverTime = $this->actingAs($user, 'sanctum')->getJson('/api/time')->json('data.server_time');

        return $this->actingAs($user, 'sanctum')->postJson('/api/attendance/sync', [
            'anchor' => ['server_time' => $serverTime, 'elapsed_realtime' => 5000, 'boot_count' => 1],
            'boot_count' => 1,
            'items' => [[
                'client_uuid' => fake()->uuid(), 'type' => $type, 'lat' => -6.2, 'lng' => 106.8,
                'elapsed_realtime' => 5000, 'device_uid' => $uid, 'face_score_local' => 0.95,
                'photo' => base64_encode(str_repeat('a', 64)),
            ]],
        ]);
    }

    private function pendingBackupCheckIn(User $user, string $approval = 'pending'): Attendance
    {
        return Attendance::create([
            'employee_id' => $user->employee->id, 'date' => '2026-10-19',
            'check_in_at' => '2026-10-19 08:00:00', 'in_lat' => -6.2, 'in_lng' => 106.8,
            'device_id' => Device::where('device_uid', 'dev-B')->value('id'),
            'is_backup_device' => true, 'approval_status' => $approval,
        ]);
    }

    /** Offline check-out from the primary phone must not clear the backup check-in's pending approval. */
    public function test_offline_checkout_keeps_pending_backup_approval(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 17, 30, 0, 'Asia/Jakarta')); // Monday
        $this->fakeVerifyMatch();
        $user = $this->employee();
        $att = $this->pendingBackupCheckIn($user);

        $this->syncAtNow($user, 'out')->assertOk()->assertJsonPath('data.0.status', 'updated');

        $att->refresh();
        $this->assertSame('pending', $att->approval_status);
        $this->assertTrue($att->is_backup_device);
    }

    /** A supervisor-rejected check-in must stay rejected after an offline check-out. */
    public function test_offline_checkout_keeps_rejected_approval(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 17, 30, 0, 'Asia/Jakarta'));
        $this->fakeVerifyMatch();
        $user = $this->employee();
        $att = $this->pendingBackupCheckIn($user, 'rejected');

        $this->syncAtNow($user, 'out')->assertOk();

        $this->assertSame('rejected', $att->refresh()->approval_status);
    }

    /** Offline check-out at 15:00 (schedule ends 17:00) must record 120 early-leave minutes, like online. */
    public function test_offline_checkout_records_early_leave_minutes(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 15, 0, 0, 'Asia/Jakarta'));
        $this->fakeVerifyMatch();
        $user = $this->employee();
        $att = Attendance::create([
            'employee_id' => $user->employee->id, 'date' => '2026-10-19',
            'check_in_at' => '2026-10-19 08:00:00', 'in_lat' => -6.2, 'in_lng' => 106.8,
        ]);

        $this->syncAtNow($user, 'out')->assertOk()->assertJsonPath('data.0.status', 'updated');

        $this->assertSame(120, $att->refresh()->early_leave_minutes);
    }

    /** Online rejects check-in on a non-workday; offline must not silently create a clean record. */
    public function test_offline_check_in_on_saturday_is_not_silently_accepted(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 24, 8, 0, 0, 'Asia/Jakarta')); // Saturday
        $this->fakeVerifyMatch();
        $user = $this->employee();

        $res = $this->syncAtNow($user, 'in')->assertOk();

        $silentlyAccepted = $res->json('data.0.status') === 'created' && $res->json('data.0.review_flag') === false;
        $this->assertFalse($silentlyAccepted, 'Saturday offline check-in created with review_flag=false');
    }

    /** Face-service unreachable: item should be stored with review flag, not fail the batch with 500. */
    public function test_offline_sync_face_service_unreachable_flags_item_instead_of_500(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 19, 8, 0, 0, 'Asia/Jakarta'));
        Http::fake(['*/verify' => Http::failedConnection()]);
        $user = $this->employee();

        $res = $this->syncAtNow($user, 'in');

        $res->assertOk()->assertJsonPath('data.0.review_flag', true);
    }
}
