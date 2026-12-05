<?php

namespace Tests\Feature\Api;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function makeEmployee(array $userOverrides = [], array $employeeOverrides = []): User
    {
        $location = WorkLocation::create([
            'name' => 'Kantor',
            'mode' => 'point',
            'lat' => -6.2,
            'lng' => 106.8,
            'radius_m' => 100,
        ]);

        $department = Department::create(['name' => 'Teknologi']);

        $user = User::create(array_merge([
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => 'password',
            'role' => 'karyawan',
            'is_active' => true,
        ], $userOverrides));

        Employee::create(array_merge([
            'user_id' => $user->id,
            'nip' => 'KRW-001',
            'name' => $user->name,
            'department_id' => $department->id,
            'work_location_id' => $location->id,
            'is_active' => true,
        ], $employeeOverrides));

        return $user;
    }

    public function test_login_with_email_returns_token(): void
    {
        $this->makeEmployee();

        $response = $this->postJson('/api/auth/login', [
            'login' => 'budi@example.com',
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'role', 'employee']]]);
    }

    public function test_login_with_nip_returns_token(): void
    {
        $this->makeEmployee();

        $this->postJson('/api/auth/login', [
            'login' => 'KRW-001',
            'password' => 'password',
        ])->assertOk()->assertJsonPath('success', true);
    }

    public function test_login_with_wrong_password_fails_with_consistent_error(): void
    {
        $this->makeEmployee();

        $this->postJson('/api/auth/login', [
            'login' => 'budi@example.com',
            'password' => 'salah',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message', 'errors' => ['login']]);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $this->makeEmployee(['is_active' => false]);

        $this->postJson('/api/auth/login', [
            'login' => 'budi@example.com',
            'password' => 'password',
        ])->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/me')
            ->assertStatus(401)
            ->assertJsonPath('success', false);
    }

    public function test_me_returns_profile_with_relations(): void
    {
        $user = $this->makeEmployee();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.role', 'karyawan')
            ->assertJsonPath('data.employee.nip', 'KRW-001')
            ->assertJsonPath('data.employee.department.name', 'Teknologi')
            ->assertJsonPath('data.employee.work_location.name', 'Kantor');
    }

    public function test_logout_revokes_current_token(): void
    {
        $this->makeEmployee();

        $token = $this->postJson('/api/auth/login', [
            'login' => 'budi@example.com',
            'password' => 'password',
        ])->json('data.token');

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->withToken($token)->getJson('/api/me')->assertStatus(401);
    }

    public function test_deactivating_user_revokes_tokens(): void
    {
        $user = User::create(['name' => 'A', 'email' => 'nonaktif@example.com', 'password' => 'password', 'role' => 'karyawan', 'is_active' => true]);
        $token = $user->createToken('mobile')->plainTextToken;

        $user->update(['is_active' => false]);

        $this->assertSame(0, $user->tokens()->count());
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_change_password_requires_current_and_revokes_other_sessions(): void
    {
        $user = User::create(['name' => 'B', 'email' => 'ganti@example.com', 'password' => 'password', 'role' => 'karyawan', 'is_active' => true, 'must_change_password' => true]);
        $current = $user->createToken('hp-ini')->plainTextToken;
        $other = $user->createToken('hp-lain')->plainTextToken;

        $this->withToken($current)->putJson('/api/me/password', [
            'current_password' => 'salah',
            'password' => 'passwordbaru1',
            'password_confirmation' => 'passwordbaru1',
        ])->assertStatus(422)->assertJsonPath('message', 'Password saat ini salah.');

        $this->withToken($current)->putJson('/api/me/password', [
            'current_password' => 'password',
            'password' => 'passwordbaru1',
            'password_confirmation' => 'passwordbaru1',
        ])->assertOk();

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('passwordbaru1', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertSame(1, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_upload_avatar_stores_file_and_serves_it(): void
    {
        Storage::fake('local');
        $user = User::create(['name' => 'C', 'email' => 'foto@example.com', 'password' => 'password', 'role' => 'karyawan', 'is_active' => true]);
        $this->actingAs($user, 'sanctum');

        $this->postJson('/api/me/avatar', ['avatar' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')])
            ->assertStatus(422);

        $url = $this->postJson('/api/me/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 200, 200)])
            ->assertOk()
            ->json('data.avatar_url');

        $this->assertStringStartsWith("/users/{$user->id}/avatar", $url);
        Storage::disk('local')->assertExists($user->fresh()->avatar_path);
        $this->get('/api'.$url)->assertOk();
    }

    public function test_must_change_password_blocks_other_endpoints_until_changed(): void
    {
        $user = User::create(['name' => 'D', 'email' => 'wajib@example.com', 'password' => 'Sementara9', 'role' => 'karyawan', 'is_active' => true, 'must_change_password' => true]);
        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/notifications')->assertForbidden()->assertJsonPath('errors.code', 'password_change_required');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->getJson('/api/me/permissions')->assertOk();

        $this->putJson('/api/me/password', [
            'current_password' => 'Sementara9',
            'password' => 'PasswordBaru1',
            'password_confirmation' => 'PasswordBaru1',
        ])->assertOk();

        $this->getJson('/api/notifications')->assertOk();
    }

    public function test_login_throttle_is_per_account_not_whole_ip(): void
    {
        $this->makeEmployee(); // budi@example.com / password
        $attempt = fn (string $login, string $password) => $this->postJson('/api/auth/login', [
            'login' => $login, 'password' => $password,
        ])->status();

        // Akun lain dicoba salah berkali-kali dari IP yang sama...
        $codes = array_map(fn () => $attempt('orang-lain@example.com', 'salah'), range(1, 7));
        $this->assertSame(429, end($codes));

        // ...Budi di Wi-Fi kantor yang sama tetap bisa login.
        $this->assertSame(200, $attempt('budi@example.com', 'password'));
    }
}
