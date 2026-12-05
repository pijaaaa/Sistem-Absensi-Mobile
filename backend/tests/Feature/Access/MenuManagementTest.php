<?php

namespace Tests\Feature\Access;

use App\Models\Menu;
use Database\Seeders\MenuSeeder;
use Database\Seeders\ModulePermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class MenuManagementTest extends TestCase
{
    use CreatesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ModulePermissionSeeder::class, RolePermissionSeeder::class, MenuSeeder::class]);
    }

    public function test_superadmin_can_open_menu_page(): void
    {
        $superadmin = $this->makeUser('superadmin');

        $this->actingAs($superadmin)->get('/menus')->assertOk();
    }

    public function test_menu_label_and_order_can_be_changed(): void
    {
        $superadmin = $this->makeUser('superadmin');
        $menu = Menu::where('platform', 'web')->where('module_id', function ($q) {
            $q->select('id')->from('modules')->where('key', 'employees');
        })->firstOrFail();

        $this->actingAs($superadmin)->post('/menus', [
            'menus' => [
                $menu->id => ['label' => 'Pegawai', 'icon' => 'users', 'sort_order' => 9, 'is_active' => 1],
            ],
        ])->assertRedirect(route('menus.index'));

        $menu->refresh();
        $this->assertSame('Pegawai', $menu->label);
        $this->assertSame(9, $menu->sort_order);
    }

    public function test_drag_and_drop_layout_moves_menus_between_groups(): void
    {
        $superadmin = $this->makeUser('superadmin');
        $menu = fn (string $key) => Menu::where('platform', 'web')
            ->whereHas('module', fn ($q) => $q->where('key', $key))->firstOrFail();
        $dataMaster = \App\Models\MenuGroup::where('label', 'Data Master')->firstOrFail();
        $sistem = \App\Models\MenuGroup::where('label', 'Sistem')->firstOrFail();
        $mobile = Menu::where('platform', 'mobile')->orderBy('sort_order')->pluck('id')->all();

        $layout = [
            'web' => [
                ['type' => 'menu', 'id' => $menu('dashboard')->id],
                // Grup baru berisi Karyawan & Perangkat, dengan urutan dibalik.
                ['type' => 'group', 'key' => 'new-1', 'label' => 'SDM', 'icon' => 'users', 'items' => [$menu('devices')->id, $menu('employees')->id]],
                ['type' => 'group', 'key' => 'g'.$dataMaster->id, 'label' => 'Data Master', 'icon' => 'building', 'items' => [$menu('departments')->id, $menu('locations')->id]],
                // Audit Log dikeluarkan dari grup.
                ['type' => 'menu', 'id' => $menu('audit_logs')->id],
            ],
            'mobile' => array_reverse($mobile),
        ];

        $this->actingAs($superadmin)->post('/menus', ['layout' => json_encode($layout)])->assertRedirect(route('menus.index'));

        $sdm = \App\Models\MenuGroup::where('label', 'SDM')->firstOrFail();
        $this->assertSame(1, $sdm->sort_order);
        $this->assertSame([$menu('devices')->id, $menu('employees')->id], $sdm->menus()->pluck('id')->all());
        $this->assertSame('building', $dataMaster->fresh()->icon);
        $this->assertNull($menu('audit_logs')->group_id);
        $this->assertSame(3, $menu('audit_logs')->sort_order);
        // Grup yang tidak dikirim (Sistem, dll.) dihapus; menunya jadi berdiri sendiri.
        $this->assertModelMissing($sistem);
        $this->assertNull($menu('settings')->group_id);
        $this->assertSame(array_reverse($mobile), Menu::where('platform', 'mobile')->orderBy('sort_order')->pluck('id')->all());
    }

    public function test_locked_menu_cannot_be_deactivated(): void
    {
        $superadmin = $this->makeUser('superadmin');
        $menu = Menu::where('is_locked', true)->firstOrFail();

        $this->actingAs($superadmin)->post('/menus', [
            'menus' => [
                $menu->id => ['label' => $menu->label, 'icon' => $menu->icon, 'sort_order' => 1],
            ],
        ]);

        $this->assertTrue($menu->refresh()->is_active);
    }
}
