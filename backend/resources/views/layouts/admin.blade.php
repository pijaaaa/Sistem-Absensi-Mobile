@php
    $sidebar = app(\App\Support\Access\MenuService::class)->groupedForRole(auth()->user()->role);
    $pending = \App\Support\PendingCounts::web();
    $isActive = fn ($menu) => request()->routeIs(\Illuminate\Support\Str::beforeLast($menu->route_or_feature_key, '.').'*')
        || request()->routeIs($menu->route_or_feature_key);
@endphp
@extends('layouts.app')

@section('body')
<div x-data="{ nav: false }" class="flex h-screen overflow-hidden bg-surface">
    {{-- Latar gelap saat menu dibuka di layar kecil --}}
    <div x-show="nav" x-transition.opacity @click="nav = false" class="fixed inset-0 z-30 bg-neutral-dark/40 lg:hidden" x-cloak></div>

    <aside :class="nav && 'translate-x-0!'"
        class="fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 -translate-x-full flex-col bg-linear-to-b from-[#1f5443] to-[#143a2e] text-white transition-transform duration-300 lg:static lg:translate-x-0">
        <div class="flex h-16 items-center justify-between border-b border-white/10 px-4">
            <div class="flex min-w-0 items-center gap-2.5">
                <img src="{{ asset('images/logo.png') }}" alt="" class="h-9 w-9 shrink-0 rounded-full shadow-[0_4px_12px_-2px_rgba(0,0,0,0.35)]">
                <div class="min-w-0 leading-tight">
                    <span class="block whitespace-nowrap text-[13px] font-semibold">Sistem Absensi Karyawan</span>
                    <p class="text-xs text-secondary/90">{{ auth()->user()->role->label() }}</p>
                </div>
            </div>
            <button type="button" @click="nav = false" class="rounded-md p-1.5 text-white/70 hover:bg-white/10 lg:hidden" aria-label="Tutup menu">
                <x-icon name="x" />
            </button>
        </div>
        <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto px-3 pb-6 pt-2" aria-label="Menu utama">
            @foreach ($sidebar as $group)
                @if ($group['label'] === null)
                    @foreach ($group['items'] as $menu)
                        @include('layouts.partials.nav-item', ['menu' => $menu, 'active' => $isActive($menu), 'count' => $pending[$menu->module->key] ?? 0])
                    @endforeach
                @else
                    @php
                        $groupActive = $group['items']->contains(fn ($m) => $isActive($m));
                        $groupCount = $group['items']->sum(fn ($m) => $pending[$m->module->key] ?? 0);
                        $groupKey = \Illuminate\Support\Str::slug($group['label']);
                    @endphp
                    {{-- Grup dropdown: terbuka bila berisi halaman aktif, selain itu ingat pilihan terakhir. --}}
                    <div x-data="{ open: {{ $groupActive ? 'true' : 'false' }} || localStorage.getItem('nav:{{ $groupKey }}') === '1' }"
                        x-init="$watch('open', v => localStorage.setItem('nav:{{ $groupKey }}', v ? '1' : '0'))" class="pt-1">
                        <button type="button" @click="open = !open" :aria-expanded="open"
                            class="group flex h-10 w-full items-center gap-3 rounded-lg px-3 text-sm transition-colors {{ $groupActive ? 'text-white' : 'text-white/70 hover:bg-white/8 hover:text-white' }}">
                            <x-icon :name="$group['icon'] ?? 'list'" class="{{ $groupActive ? 'text-secondary' : 'text-white/55 group-hover:text-white' }}" />
                            <span class="flex-1 truncate text-left font-medium">{{ $group['label'] }}</span>
                            @if ($groupCount > 0)
                                <span x-show="!open" class="rounded-full bg-status-bad px-1.5 text-[11px] font-semibold tabular-nums text-white">{{ $groupCount }}</span>
                            @endif
                            <svg :class="open && 'rotate-90'" class="shrink-0 text-white/50 transition-transform duration-200" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                        <div x-show="open" x-transition.opacity.duration.150ms @unless ($groupActive) x-cloak @endunless
                            class="ml-[22px] space-y-0.5 border-l border-white/10 pl-3">
                            @foreach ($group['items'] as $menu)
                                @include('layouts.partials.nav-item', ['menu' => $menu, 'active' => $isActive($menu), 'count' => $pending[$menu->module->key] ?? 0, 'nested' => true])
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </nav>
    </aside>

    <div class="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
        <header class="flex h-16 shrink-0 items-center justify-between gap-4 border-b border-line bg-white/80 px-4 backdrop-blur sm:px-6 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" @click="nav = true" class="-ml-1 rounded-md p-1.5 text-muted hover:bg-surface lg:hidden" aria-label="Buka menu">
                    <x-icon name="menu" :size="20" />
                </button>
                <h1 class="truncate text-base font-semibold text-neutral-dark">@yield('title', 'Admin')</h1>
            </div>
            <div class="flex items-center gap-1">
                <a href="{{ route('profile.edit') }}" class="flex h-9 items-center gap-2 rounded-lg pl-1 pr-2.5 text-sm text-neutral-dark transition-colors hover:bg-primary-soft">
                    <span class="flex h-7 w-7 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white">{{ \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('') }}</span>
                    <span class="hidden sm:inline">{{ auth()->user()->name }}</span>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex h-9 items-center gap-2 rounded-lg px-2.5 text-sm text-muted transition-colors hover:bg-status-bad-soft hover:text-status-bad">
                        <x-icon name="log-out" :size="16" />
                        <span class="hidden sm:inline">Keluar</span>
                    </button>
                </form>
            </div>
        </header>

        <main class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
            <div class="mx-auto max-w-[1440px]">
                @if (session('status'))
                    <div class="rise mb-4 flex items-center gap-2.5 rounded-lg border border-status-ok/20 bg-status-ok-soft px-4 py-3 text-sm text-status-ok">
                        <x-icon name="check-circle" :size="18" />{{ session('status') }}
                    </div>
                @endif
                @if (session('error'))
                    <div class="rise mb-4 flex items-center gap-2.5 rounded-lg border border-status-bad/20 bg-status-bad-soft px-4 py-3 text-sm text-status-bad" role="alert">
                        <x-icon name="alert" :size="18" />{{ session('error') }}
                    </div>
                @endif
                @yield('content')
            </div>
        </main>
        <script>
            document.querySelectorAll('form[data-auto-filter]').forEach((form) => {
                form.querySelectorAll('select, input[type="date"]').forEach((field) => field.addEventListener('change', () => form.requestSubmit()));
                form.querySelectorAll('input[type="number"]').forEach((field) => field.addEventListener('change', () => form.requestSubmit()));
                form.querySelectorAll('input[type="search"], input[name="action"]').forEach((field) => {
                    let timer;
                    field.addEventListener('input', () => {
                        clearTimeout(timer);
                        timer = setTimeout(() => form.requestSubmit(), 350);
                    });
                });
                form.querySelector('button[type="submit"]')?.remove();
            });
        </script>
    </div>
</div>
@endsection
