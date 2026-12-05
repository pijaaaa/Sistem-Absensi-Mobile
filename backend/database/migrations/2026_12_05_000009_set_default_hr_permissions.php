<?php

use App\Models\Permission;
use App\Models\RolePermission;
use App\Support\Access\PermissionService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Izin HR disetel ke daftar bawaan (operasional harian di web + absen sendiri di aplikasi).
 * Sebelumnya HR hanya tersisa beberapa izin sehingga hampir semua halaman tertutup.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = Permission::whereIn('key', RolePermissionSeeder::keysFor('hr'))->pluck('id');
        if ($ids->isEmpty()) {
            return; // instalasi baru: izin dibuat & diberikan oleh seeder
        }

        RolePermission::where('role', 'hr')->whereNotIn('permission_id', $ids)->delete();
        foreach ($ids as $id) {
            RolePermission::firstOrCreate(['role' => 'hr', 'permission_id' => $id]);
        }

        app(PermissionService::class)->flushAll();
    }

    public function down(): void
    {
        // Tidak dikembalikan: atur ulang lewat Manajemen Akses bila perlu.
    }
};
