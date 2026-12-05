<?php

use App\Models\Menu;
use App\Models\Module;
use App\Support\Access\PermissionService;
use Illuminate\Database\Migrations\Migration;

/** Istilah web admin: Department → Departemen, Device → Perangkat (menu & nama modul). */
return new class extends Migration
{
    private const LABELS = ['departments' => ['Department', 'Departemen'], 'devices' => ['Device', 'Perangkat']];

    public function up(): void
    {
        $this->apply(1);
    }

    public function down(): void
    {
        $this->apply(0);
    }

    private function apply(int $to): void
    {
        foreach (self::LABELS as $key => $labels) {
            $module = Module::where('key', $key)->first();
            if (! $module) {
                continue;
            }
            $module->update(['label' => $labels[$to]]);
            Menu::where('platform', 'web')->where('module_id', $module->id)->update(['label' => $labels[$to]]);
        }
        app(PermissionService::class)->flushAll();
    }
};
