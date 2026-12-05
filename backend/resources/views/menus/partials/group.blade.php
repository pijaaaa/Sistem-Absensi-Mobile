{{-- Grup dropdown sidebar beserta daftar menunya. $key, $label, $icon, $items, $icons --}}
<div data-type="group" data-key="{{ $key }}" x-data="{ icon: @js($icon ?? 'list') }"
    class="rounded-xl border border-line bg-surface/60 p-2">
    <div class="flex items-center gap-3 px-1 py-1">
        <button type="button" class="drag-handle cursor-grab touch-none rounded p-1 text-faint hover:bg-white hover:text-neutral-dark active:cursor-grabbing" aria-label="Seret grup">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="6" r="1.5"/><circle cx="15" cy="6" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="18" r="1.5"/><circle cx="15" cy="18" r="1.5"/></svg>
        </button>
        <span class="icon-chip h-8 w-8 rounded-lg bg-primary text-white">
            <svg width="16" height="16" aria-hidden="true"><use :href="'#ico-' + icon"></use></svg>
        </span>
        <input data-group-label value="{{ $label }}" placeholder="Nama grup" aria-label="Nama grup" required maxlength="50"
            class="h-8 min-w-0 flex-1 rounded-md border border-transparent bg-transparent px-2 text-sm font-semibold hover:border-line focus:bg-white">
        <select data-group-icon x-model="icon" aria-label="Ikon grup" class="h-8 rounded-md border border-line bg-white px-2 text-xs">
            @foreach ($icons as $name)
                <option value="{{ $name }}">{{ $name }}</option>
            @endforeach
        </select>
        <button type="button" @click="removeGroup($el)" class="btn btn-sm btn-ghost-danger w-8 px-0" title="Hapus grup (menunya dikeluarkan dari grup)" aria-label="Hapus grup">
            <x-icon name="trash" :size="16" />
        </button>
    </div>
    <div data-group-list class="ml-9 mt-1 min-h-11 space-y-1.5 border-l-2 border-dashed border-line pb-1 pl-3">
        @foreach ($items as $menu)
            @include('menus.partials.item', ['menu' => $menu, 'icons' => $icons])
        @endforeach
    </div>
    <p data-empty class="ml-12 pb-2 text-xs text-faint {{ count($items) ? 'hidden' : '' }}">Seret menu ke sini</p>
</div>
