{{-- Satu baris menu yang bisa diseret. $menu, $icons, $compact (panel sempit: tanpa kolom rute) --}}
@php($compact ??= false)
<div data-type="menu" data-id="{{ $menu->id }}" x-data="{ icon: @js($menu->icon ?? 'list'), active: @js((bool) $menu->is_active) }"
    class="group/item flex items-center gap-3 rounded-lg border border-line bg-white px-3 py-2 shadow-[0_1px_2px_rgba(16,36,27,0.04)] transition-shadow hover:shadow-[0_4px_12px_-4px_rgba(16,36,27,0.15)]"
    :class="! active && 'opacity-60'">
    <button type="button" class="drag-handle cursor-grab touch-none rounded p-1 text-faint hover:bg-surface hover:text-neutral-dark active:cursor-grabbing" aria-label="Seret untuk memindahkan {{ $menu->label }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
    </button>
    <span class="icon-chip h-8 w-8 rounded-lg bg-primary-soft text-primary">
        <svg width="16" height="16" aria-hidden="true"><use :href="'#ico-' + icon"></use></svg>
    </span>
    <input name="menus[{{ $menu->id }}][label]" value="{{ $menu->label }}" aria-label="Label menu"
        class="h-8 min-w-0 flex-1 rounded-md border border-transparent bg-transparent px-2 text-sm font-medium hover:border-line focus:bg-white">
    <select name="menus[{{ $menu->id }}][icon]" x-model="icon" aria-label="Ikon menu" class="h-8 shrink-0 rounded-md border border-line px-2 text-xs {{ $compact ? 'w-24' : 'hidden sm:block' }}">
        {{-- Ikon yang sedang dipakai selalu ada di pilihan (mis. ikon khusus aplikasi HP) agar tidak tertimpa. --}}
        @foreach (collect($icons)->push($menu->icon ?? 'list')->unique() as $name)
            <option value="{{ $name }}">{{ $name }}</option>
        @endforeach
    </select>
    @unless ($compact)
        <span class="hidden w-40 truncate font-mono text-[11px] text-faint 2xl:block" title="{{ $menu->route_or_feature_key }}">{{ $menu->route_or_feature_key }}</span>
    @endunless
    @if ($menu->is_locked)
        <input type="hidden" name="menus[{{ $menu->id }}][is_active]" value="1">
        <span class="inline-flex items-center gap-1 rounded-full bg-status-off-soft px-2 py-0.5 text-[11px] text-muted" title="Menu inti, selalu aktif">
            <x-icon name="shield" :size="12" />Terkunci
        </span>
    @else
        <label class="relative inline-flex cursor-pointer items-center" title="Tampilkan menu">
            <input type="checkbox" name="menus[{{ $menu->id }}][is_active]" value="1" x-model="active" class="peer sr-only">
            <span class="h-5 w-9 rounded-full bg-line transition-colors peer-checked:bg-primary peer-focus-visible:ring-2 peer-focus-visible:ring-primary/40"></span>
            <span class="absolute left-0.5 h-4 w-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4"></span>
        </label>
    @endif
</div>
