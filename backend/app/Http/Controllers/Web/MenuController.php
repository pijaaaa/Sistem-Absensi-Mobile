<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\MenuGroup;
use App\Support\Access\MenuService;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MenuController extends Controller
{
    /** Ikon yang tersedia di komponen x-icon (untuk pilihan ikon menu & grup). */
    public const ICONS = [
        'home', 'activity', 'users', 'building', 'map-pin', 'calendar', 'calendar-days', 'file-text', 'clock',
        'check-circle', 'bar-chart', 'flag', 'smartphone', 'list', 'shield', 'menu', 'settings', 'cog', 'alert', 'user', 'inbox',
    ];

    public function __construct(private MenuService $menus) {}

    public function index(): View
    {
        $web = Menu::with('module')->where('platform', 'web')->orderBy('sort_order')->get();
        $groups = MenuGroup::where('platform', 'web')->orderBy('sort_order')->get();

        // Tingkat atas web: menu tanpa grup & grup, berbagi satu urutan.
        $top = $web->whereNull('group_id')->map(fn ($m) => ['type' => 'menu', 'sort' => [$m->sort_order, 0], 'menu' => $m])
            ->concat($groups->map(fn ($g) => [
                'type' => 'group', 'sort' => [$g->sort_order, 1], 'group' => $g,
                'items' => $web->where('group_id', $g->id)->sortBy('sort_order')->values(),
            ]))
            ->sortBy([fn ($a, $b) => $a['sort'] <=> $b['sort']])
            ->values();

        $mobile = Menu::with('module')->where('platform', 'mobile')->orderBy('sort_order')->get();

        return view('menus.index', ['top' => $top, 'mobile' => $mobile, 'icons' => self::ICONS]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'menus' => ['array'],
            'menus.*.label' => ['nullable', 'string', 'max:50'],
            'menus.*.icon' => ['nullable', 'string', 'max:30'],
            'layout' => ['nullable', 'json'],
        ]);

        $old = $this->snapshot();

        DB::transaction(function () use ($request) {
            foreach ($request->input('menus', []) as $id => $data) {
                $menu = Menu::find($id);
                if (! $menu) {
                    continue;
                }

                $menu->update([
                    'label' => $data['label'] ?? $menu->label,
                    'icon' => $data['icon'] ?? $menu->icon,
                    'sort_order' => (int) ($data['sort_order'] ?? $menu->sort_order),
                    'is_active' => $menu->is_locked ? true : ! empty($data['is_active']),
                ]);
            }

            if ($request->filled('layout')) {
                $this->applyLayout(json_decode($request->input('layout'), true) ?: []);
            }
        });

        AuditLogger::record('menus.updated', null, $old, $this->snapshot());
        $this->menus->flushAll();

        return redirect()->route('menus.index')->with('status', 'Menu berhasil disimpan');
    }

    /**
     * Susunan hasil drag & drop:
     * { web: [ {type: menu, id} | {type: group, key, label, icon, items: [id…]} ], mobile: [id…] }
     *
     * @param  array<string, mixed>  $layout
     */
    private function applyLayout(array $layout): void
    {
        $webIds = Menu::where('platform', 'web')->pluck('id')->all();
        $keptGroups = [];

        foreach (array_values($layout['web'] ?? []) as $order => $entry) {
            if (($entry['type'] ?? null) === 'menu') {
                $this->placeMenu((int) ($entry['id'] ?? 0), $webIds, null, $order);

                continue;
            }

            $label = trim((string) ($entry['label'] ?? ''));
            if ($label === '' || mb_strlen($label) > 50) {
                throw ValidationException::withMessages(['layout' => 'Nama grup wajib diisi (maks. 50 karakter).']);
            }
            $icon = in_array($entry['icon'] ?? null, self::ICONS, true) ? $entry['icon'] : 'list';
            $key = (string) ($entry['key'] ?? '');

            $group = str_starts_with($key, 'g') ? MenuGroup::where('platform', 'web')->find((int) substr($key, 1)) : null;
            $group ??= new MenuGroup(['platform' => 'web']);
            $group->fill(['label' => $label, 'icon' => $icon, 'sort_order' => $order])->save();
            $keptGroups[] = $group->id;

            foreach (array_values($entry['items'] ?? []) as $i => $id) {
                $this->placeMenu((int) $id, $webIds, $group->id, $i);
            }
        }

        if (array_key_exists('web', $layout)) {
            // Grup yang dihapus di halaman: menunya (bila masih ada) jadi berdiri sendiri lewat nullOnDelete.
            MenuGroup::where('platform', 'web')->whereNotIn('id', $keptGroups)->delete();
        }

        $mobileIds = Menu::where('platform', 'mobile')->pluck('id')->all();
        foreach (array_values($layout['mobile'] ?? []) as $order => $id) {
            if (in_array((int) $id, $mobileIds, true)) {
                Menu::whereKey((int) $id)->update(['sort_order' => $order]);
            }
        }
    }

    /** @param  array<int, int>  $webIds */
    private function placeMenu(int $id, array $webIds, ?int $groupId, int $order): void
    {
        if (in_array($id, $webIds, true)) {
            Menu::whereKey($id)->update(['group_id' => $groupId, 'sort_order' => $order]);
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        return [
            'menus' => Menu::query()->get(['id', 'label', 'icon', 'sort_order', 'is_active', 'group_id'])->toArray(),
            'groups' => MenuGroup::query()->get(['id', 'label', 'icon', 'sort_order'])->toArray(),
        ];
    }
}
