<?php

namespace App\Support\Access;

use App\Enums\Role;
use App\Models\Menu;
use App\Models\MenuGroup;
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
     * Menu web untuk sidebar: menu tanpa grup & grup dropdown (dari tabel menu_groups),
     * berbagi satu urutan tingkat atas. Grup tanpa menu yang boleh dilihat tidak tampil.
     *
     * @return Collection<int, array{label: ?string, icon: ?string, items: Collection<int, Menu>}>
     */
    public function groupedForRole(Role|string $role): Collection
    {
        $groups = collect(Cache::rememberForever('menu-groups:web', fn () => MenuGroup::where('platform', 'web')
            ->get(['id', 'label', 'icon', 'sort_order'])
            ->map(fn (MenuGroup $g) => $g->only(['id', 'label', 'icon', 'sort_order']))
            ->all()))->keyBy('id');

        $entries = [];
        foreach ($this->forRole($role, 'web') as $menu) {
            $group = $groups->get($menu->group_id);
            if ($group === null) {
                $entries[] = ['sort' => [(int) $menu->sort_order, 0], 'label' => null, 'icon' => null, 'items' => new Collection([$menu])];
                continue;
            }
            $entries['g'.$group['id']] ??= ['sort' => [(int) $group['sort_order'], 1], 'label' => $group['label'], 'icon' => $group['icon'], 'items' => new Collection];
            $entries['g'.$group['id']]['items']->push($menu);
        }

        return collect(array_values($entries))
            ->sortBy([fn ($a, $b) => $a['sort'] <=> $b['sort']])
            ->map(fn ($e) => [
                'label' => $e['label'],
                'icon' => $e['icon'],
                'items' => $e['items']->sortBy('sort_order')->values(),
            ])
            ->values();
    }

    public function flushAll(): void
    {
        $this->permissions->flushAll();
    }
}
