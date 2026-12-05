<?php

use App\Enums\PermissionAction;
use App\Models\Menu;
use App\Models\Module;
use App\Models\Permission;
use App\Support\Access\PermissionService;
use Illuminate\Database\Migrations\Migration;

/**
 * Menu web:
 * - "Monitoring Absensi" (halaman sudah ada, modul/menu belum terdaftar di DB lama) tepat setelah Dashboard.
 * - "Jadwal Kerja" & "Keterlambatan" dihapus dari sidebar: isinya sudah ada di halaman Pengaturan.
 */
return new class extends Migration
{
    public function up(): void
    {
        $module = Module::firstOrCreate(
            ['key' => 'attendance_monitoring'],
            ['label' => 'Monitoring Absensi', 'platform' => 'web', 'extra_actions' => [], 'sort_order' => 99],
        );

        foreach (PermissionAction::standard() as $action) {
            Permission::firstOrCreate(
                ['key' => "attendance_monitoring.{$action->value}"],
                ['module_id' => $module->id, 'action' => $action->value],
            );
        }

        $service = app(PermissionService::class);
        $service->grant('hr', 'attendance_monitoring.view');

        if (! Menu::where('platform', 'web')->where('module_id', $module->id)->exists()) {
            $dashboardOrder = Menu::where('platform', 'web')->where('route_or_feature_key', 'dashboard')->value('sort_order') ?? 0;
            Menu::where('platform', 'web')->where('sort_order', '>', $dashboardOrder)->increment('sort_order');
            Menu::create([
                'platform' => 'web',
                'module_id' => $module->id,
                'label' => 'Monitoring Absensi',
                'icon' => 'activity',
                'sort_order' => $dashboardOrder + 1,
                'route_or_feature_key' => 'attendance-monitoring.index',
                'is_active' => true,
                'is_locked' => false,
            ]);
        }

        Menu::where('platform', 'web')->whereIn('route_or_feature_key', ['schedule.index', 'lateness.index'])->delete();

        $service->flushAll();
    }

    public function down(): void
    {
        // Tidak dikembalikan: menu bisa diatur ulang lewat Manajemen Menu / MenuSeeder.
    }
};
