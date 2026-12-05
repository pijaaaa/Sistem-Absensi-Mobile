<?php

use App\Support\Access\PermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grup dropdown sidebar web disimpan di database agar bisa diatur lewat Manajemen Menu
 * (drag & drop). Grup & menu tanpa grup berbagi satu urutan tingkat atas (sort_order).
 */
return new class extends Migration
{
    /** Pengelompokan awal (sebelumnya MenuService::WEB_GROUPS). */
    private const GROUPS = [
        ['Kehadiran', 'activity', ['attendance_monitoring', 'attendance_reports']],
        ['Persetujuan', 'check-circle', ['leave_requests', 'attendance_corrections', 'attendance_approval', 'review']],
        ['Data Master', 'users', ['employees', 'departments', 'locations', 'devices']],
        ['Cuti & Libur', 'calendar-days', ['leave_quota', 'holidays']],
        ['Sistem', 'settings', ['settings', 'access', 'menus', 'audit_logs']],
    ];

    public function up(): void
    {
        Schema::create('menu_groups', function (Blueprint $table) {
            $table->id();
            $table->string('platform')->default('web');
            $table->string('label');
            $table->string('icon')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('menus', function (Blueprint $table) {
            $table->foreignId('group_id')->nullable()->after('parent_id')->constrained('menu_groups')->nullOnDelete();
        });

        $moduleIds = DB::table('modules')->pluck('id', 'key');
        // Menu tanpa grup (Dashboard) di urutan 0, lalu grup berurutan.
        foreach (self::GROUPS as $i => [$label, $icon, $modules]) {
            $groupId = DB::table('menu_groups')->insertGetId([
                'platform' => 'web', 'label' => $label, 'icon' => $icon, 'sort_order' => $i + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids = collect($modules)->map(fn ($key) => $moduleIds[$key] ?? null)->filter()->all();
            DB::table('menus')->where('platform', 'web')->whereIn('module_id', $ids)->update(['group_id' => $groupId]);
        }
        DB::table('menus')->where('platform', 'web')->whereNull('group_id')->update(['sort_order' => 0]);

        app(PermissionService::class)->flushAll();
    }

    public function down(): void
    {
        Schema::table('menus', function (Blueprint $table) {
            $table->dropConstrainedForeignId('group_id');
        });
        Schema::dropIfExists('menu_groups');
        app(PermissionService::class)->flushAll();
    }
};
