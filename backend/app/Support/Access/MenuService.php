<?php

namespace App\Support\Access;

use App\Enums\Role;
use App\Models\Menu;
use App\Models\Module;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class MenuService
{
    public function __construct(private PermissionService $permissions) {}

    /**
     * Menu aktif untuk suatu role pada suatu platform, disaring izin view modulnya.
     * Menu tampil jika is_active DAN role punya izin "view" pada modul menu tsb.
     *
     * @return Collection<int, Menu>
     */
    public function forRole(Role|string $role, string $platform): Collection
    {
        $roleValue = $role instanceof Role ? $role->value : $role;

        // ponytail: cache primitif, bukan model — hindari __PHP_Incomplete_Class saat kelas berubah.
        $rows = Cache::rememberForever("menus:$platform:$roleValue", function () use ($roleValue, $platform) {
            $keys = $this->permissions->keysForRole($roleValue);

            return Menu::query()
                ->where('platform', $platform)
                ->where('is_active', true)
                ->with('module')
                ->orderBy('sort_order')
                ->get()
                ->filter(fn (Menu $menu) => in_array($menu->module->key.'.view', $keys, true))
                ->map(fn (Menu $menu) => $menu->getAttributes() + ['module_key' => $menu->module->key])
                ->values()
                ->all();
        });

        return (new Collection($rows))->map(function (array $row) {
            $menu = (new Menu)->newFromBuilder($row);
            $menu->setRelation('module', (new Module)->newFromBuilder(['key' => $row['module_key']]));

            return $menu;
        });
    }

    /**
     * Grup sidebar web: modul → [label grup, ikon grup]. null = berdiri sendiri (tanpa dropdown).
     * Modul yang belum terdaftar di sini masuk grup "Lainnya" agar tidak hilang.
     */
    public const WEB_GROUPS = [
        'dashboard' => null,
        'attendance_monitoring' => ['Kehadiran', 'activity'],
        'attendance_reports' => ['Kehadiran', 'activity'],
        'leave_requests' => ['Persetujuan', 'check-circle'],
        'attendance_corrections' => ['Persetujuan', 'check-circle'],
        'attendance_approval' => ['Persetujuan', 'check-circle'],
        'review' => ['Persetujuan', 'check-circle'],
        'employees' => ['Data Master', 'users'],
        'departments' => ['Data Master', 'users'],
        'locations' => ['Data Master', 'users'],
        'devices' => ['Data Master', 'users'],
        'leave_quota' => ['Cuti & Libur', 'calendar-days'],
        'holidays' => ['Cuti & Libur', 'calendar-days'],
        'settings' => ['Sistem', 'settings'],
        'access' => ['Sistem', 'settings'],
        'menus' => ['Sistem', 'settings'],
        'audit_logs' => ['Sistem', 'settings'],
    ];

    /**
     * Menu web dikelompokkan untuk sidebar.
     *
     * @return Collection<int, array{label: ?string, icon: ?string, items: Collection<int, Menu>}>
     */
    public function groupedForRole(Role|string $role): Collection
    {
        $groups = [];

        foreach ($this->forRole($role, 'web') as $menu) {
            $group = array_key_exists($menu->module->key, self::WEB_GROUPS)
                ? self::WEB_GROUPS[$menu->module->key]
                : ['Lainnya', 'list'];
            $key = $group[0] ?? 'single:'.$menu->module->key;
            $groups[$key] ??= ['label' => $group[0] ?? null, 'icon' => $group[1] ?? null, 'items' => new Collection];
            $groups[$key]['items']->push($menu);
        }

        // Menu tunggal (Dashboard) di atas, lalu grup sesuai urutan baku; menu di dalam grup tetap ikut sort_order.
        $order = ['Kehadiran', 'Persetujuan', 'Data Master', 'Cuti & Libur', 'Sistem', 'Lainnya'];

        return collect(array_values($groups))
            ->sortBy(fn ($g) => $g['label'] === null ? -1 : (array_search($g['label'], $order, true) === false ? 99 : array_search($g['label'], $order, true)))
            ->values();
    }

    public function flushAll(): void
    {
        $this->permissions->flushAll();
    }
}
