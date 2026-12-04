<?php

use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Tab mobile "Profil" menjadi "Pengaturan"; profil akun kini halaman
 * tersendiri yang dibuka dari kartu di tab Pengaturan.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('menus')
            ->where('platform', 'mobile')
            ->where('route_or_feature_key', 'profile')
            ->update(['label' => 'Pengaturan', 'icon' => 'settings']);

        $this->forgetMobileMenuCache();
    }

    public function down(): void
    {
        DB::table('menus')
            ->where('platform', 'mobile')
            ->where('route_or_feature_key', 'profile')
            ->update(['label' => 'Profil', 'icon' => 'user']);

        $this->forgetMobileMenuCache();
    }

    /** MenuService menyimpan menu per role selamanya; buang hanya cache menu mobile. */
    private function forgetMobileMenuCache(): void
    {
        foreach (Role::cases() as $role) {
            Cache::forget("menus:mobile:{$role->value}");
        }
    }
};
