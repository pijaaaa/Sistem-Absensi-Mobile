<?php

namespace Tests\Feature\Web;

use Database\Seeders\MenuSeeder;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/** Ganti akun superadmin → HR di web admin dengan login sungguhan (bukan actingAs). */
class AccountSwitchTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, MenuSeeder::class, ScheduleSeeder::class]);
        $this->makeUser('superadmin', ['email' => 'admin@example.com', 'name' => 'Super Admin']);
        $this->makeUser('hr', ['email' => 'hr@example.com', 'name' => 'Rina HR']);
    }

    public function test_logout_then_login_as_hr_shows_hr_session(): void
    {
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->get('/access')->assertOk();
        $this->post('/logout')->assertRedirect(route('login'));

        $this->post('/login', ['email' => 'hr@example.com', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->get('/dashboard')->assertOk()->assertSee('Rina HR')->assertDontSee('Super Admin')->assertDontSee('Manajemen Akses');
    }

    public function test_intended_page_of_previous_account_does_not_send_hr_to_403(): void
    {
        // Sesi superadmin berakhir saat membuka Manajemen Akses → URL itu disimpan sebagai "intended".
        $this->get('/access')->assertRedirect(route('login'));

        $this->post('/login', ['email' => 'hr@example.com', 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_intended_page_kept_when_account_may_open_it(): void
    {
        $this->get('/employees')->assertRedirect(route('login'));

        $this->post('/login', ['email' => 'hr@example.com', 'password' => 'password'])
            ->assertRedirect(url('/employees'));
    }

    public function test_login_page_while_signed_in_offers_switch_account(): void
    {
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'password']);

        $this->get('/login')->assertOk()->assertSee('Anda sedang masuk sebagai')->assertSee('Super Admin')
            ->assertSee('Keluar & ganti akun', false);
    }

    public function test_profile_password_change_requires_current_password(): void
    {
        $admin = \App\Models\User::where('email', 'admin@example.com')->firstOrFail();
        $token = $admin->createToken('hp')->plainTextToken;
        $this->actingAs($admin);

        $this->put('/profile', ['section' => 'password', 'current_password' => 'salah', 'password' => 'BaruSekali9', 'password_confirmation' => 'BaruSekali9'])
            ->assertSessionHasErrors('current_password', null, 'password');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('password', $admin->fresh()->password));

        $this->put('/profile', ['section' => 'password', 'current_password' => 'password', 'password' => 'BaruSekali9', 'password_confirmation' => 'BaruSekali9'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('BaruSekali9', $admin->fresh()->password));
        $this->assertSame(0, $admin->tokens()->count(), 'Login aplikasi dengan password lama harus dicabut');

        $this->put('/profile', ['section' => 'profile', 'name' => 'Admin Utama'])->assertSessionHasNoErrors();
        $this->assertSame('Admin Utama', $admin->fresh()->name);
        unset($token);
    }

    public function test_authenticated_pages_are_not_cached_by_browser(): void
    {
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'password']);

        $cache = (string) $this->get('/dashboard')->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cache);
    }
}
