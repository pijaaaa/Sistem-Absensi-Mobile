@php
    $href = \Illuminate\Support\Facades\Route::has($menu->route_or_feature_key) ? route($menu->route_or_feature_key) : '#';
    $nested ??= false;
@endphp
<a href="{{ $href }}" @if ($active) aria-current="page" @endif
    class="group relative flex items-center gap-3 rounded-lg px-3 text-sm transition-all duration-200 {{ $nested ? 'h-9' : 'h-10' }} {{ $active ? 'bg-white/12 font-medium text-white shadow-[inset_0_1px_0_rgba(255,255,255,0.08)]' : 'text-white/70 hover:bg-white/8 hover:text-white hover:translate-x-0.5' }}">
    @if ($active)
        <span class="absolute inset-y-2 {{ $nested ? '-left-[13px]' : '-left-3' }} w-1 rounded-r-full bg-secondary"></span>
    @endif
    @unless ($nested)
        <x-icon :name="$menu->icon ?? 'list'" class="transition-colors {{ $active ? 'text-secondary' : 'text-white/55 group-hover:text-white' }}" />
    @endunless
    <span class="flex-1 truncate">{{ $menu->label }}</span>
    @if ($count > 0)
        <span class="rounded-full bg-status-bad px-1.5 text-[11px] font-semibold tabular-nums text-white" title="{{ $count }} menunggu">{{ $count }}</span>
    @endif
</a>
