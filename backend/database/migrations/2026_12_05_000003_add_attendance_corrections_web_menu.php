<?php

use App\Enums\Role;
use App\Models\Menu;
use App\Models\Module;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    /** Menu web "Koreksi Absen" (HR memutuskan koreksi milik manager), tepat setelah "Pengajuan". */
    public function up(): void
    {
        $module = Module::where('key', 'attendance_corrections')->first();
        if (! $module) {
            return;
        }

        $after = Menu::where('platform', 'web')
            ->whereHas('module', fn ($q) => $q->where('key', 'leave_requests'))
            ->value('sort_order') ?? 99;

        Menu::updateOrCreate(
            ['platform' => 'web', 'module_id' => $module->id],
            [
                'label' => 'Koreksi Absen',
                'icon' => 'clock',
                'sort_order' => $after,
                'route_or_feature_key' => 'attendance-corrections.index',
                'is_active' => true,
                'is_locked' => false,
            ],
        );

        $this->forgetWebMenuCache();
    }

    public function down(): void
    {
        $module = Module::where('key', 'attendance_corrections')->first();
        if ($module) {
            Menu::where('platform', 'web')->where('module_id', $module->id)->delete();
        }
        $this->forgetWebMenuCache();
    }

    private function forgetWebMenuCache(): void
    {
        foreach (Role::cases() as $role) {
            Cache::forget("menus:web:{$role->value}");
        }
    }
};
