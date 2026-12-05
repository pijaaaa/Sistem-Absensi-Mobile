<?php

namespace Tests\Feature\Access;

use App\Models\Permission;
use App\Models\RolePermission;
use App\Support\Access\PermissionService;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AccessManagementTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class]);
    }

    public function test_superadmin_can_open_access_page(): void
    {
        $superadmin = $this->makeUser('superadmin');

        $this->actingAs($superadmin)->get('/access')->assertOk();
    }

    public function test_checking_update_does_not_enable_delete(): void
    {
        $superadmin = $this->makeUser('superadmin');

        $this->actingAs($superadmin)->post('/access', [
            'matrix' => [
                'karyawan' => [
                    'departments.view' => 1,
                    'departments.update' => 1,
                ],
            ],
        ])->assertRedirect(route('access.index'));

        $service = app(PermissionService::class);
        $granted = $service->granted('karyawan');

        $this->assertTrue($granted->contains('departments.update'));
        $this->assertFalse($granted->contains('departments.delete'));
    }

    public function test_superadmin_cannot_revoke_locked_access_permission(): void
    {
        $permission = Permission::where('key', 'access.view')->firstOrFail();
        RolePermission::create(['role' => 'superadmin', 'permission_id' => $permission->id]);

        $superadmin = $this->makeUser('superadmin');

        // Kirim matriks tanpa access.view untuk superadmin.
        $this->actingAs($superadmin)->post('/access', [
            'matrix' => ['superadmin' => ['employees.view' => 1]],
        ]);

        $this->assertDatabaseHas('role_permissions', [
            'role' => 'superadmin',
            'permission_id' => $permission->id,
        ]);
    }

    public function test_saving_page_unchanged_keeps_all_role_permissions(): void
    {
        $superadmin = $this->makeUser('superadmin');
        $service = app(PermissionService::class);
        $before = collect(['karyawan', 'manager_department', 'hr'])->mapWithKeys(fn ($r) => [$r => $service->granted($r)->sort()->values()->all()]);

        // Kirim balik semua checkbox yang tercentang di halaman, seperti menekan Simpan tanpa perubahan.
        $html = $this->actingAs($superadmin)->get('/access')->assertOk()->getContent();
        preg_match_all('/<input type="checkbox" name="matrix\[([a-z_]+)\]\[([a-z_.]+)\]" value="1" data-role="[a-z_]+"\s+aria-label="[^"]*" checked>/', $html, $m, PREG_SET_ORDER);
        $matrix = [];
        foreach ($m as [, $role, $key]) {
            $matrix[$role][$key] = 1;
        }

        $this->post('/access', ['matrix' => $matrix])->assertRedirect(route('access.index'));

        foreach ($before as $role => $keys) {
            $this->assertSame($keys, $service->granted($role)->sort()->values()->all(), "Izin {$role} berubah");
        }
        $this->assertContains('attendance.create', $before['hr']); // HR juga absen lewat aplikasi
        $this->assertNotContains('access.view', $before['hr']);
    }

    public function test_permission_changes_are_audited(): void
    {
        $superadmin = $this->makeUser('superadmin');

        $this->actingAs($superadmin)->post('/access', [
            'matrix' => ['karyawan' => ['departments.view' => 1]],
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'access.updated']);
    }
}
