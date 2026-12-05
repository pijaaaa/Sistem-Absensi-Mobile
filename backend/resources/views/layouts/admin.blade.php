@php
    $sidebar = app(\App\Support\Access\MenuService::class)->forRole(auth()->user()->role, 'web');
@endphp
@extends('layouts.app')

@section('body')
<div x-data="{ nav: false }" class="flex h-screen overflow-hidden bg-surface">
    {{-- Latar gelap saat menu dibuka di layar kecil --}}
    <div x-show="nav" x-transition.opacity @click="nav = false" class="fixed inset-0 z-30 bg-neutral-dark/40 lg:hidden" x-cloak></div>

    <aside :class="nav && 'translate-x-0!'"
        class="fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 -translate-x-full flex-col bg-linear-to-b from-[#1f5443] to-[#143a2e] text-white transition-transform duration-300 lg:static lg:translate-x-0">
        <div class="flex h-16 items-center justify-between border-b border-white/10 px-5">
            <div class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-secondary text-neutral-dark shadow-[0_4px_12px_-2px_rgba(245,158,11,0.5)]">
                    <x-icon name="clock" :size="20" class="stroke-2" />
                </span>
                <div class="leading-tight">
                    <span class="text-base font-semibold">Absensi</span>
                    <p class="text-xs text-white/55">Panel HR</p>
                </div>
            </div>
            <button type="button" @click="nav = false" class="rounded-md p-1.5 text-white/70 hover:bg-white/10 lg:hidden" aria-label="Tutup menu">
                <x-icon name="x" />
            </button>
        </div>
        <nav class="min-h-0 flex-1 space-y-1 overflow-y-auto px-3 pb-6 pt-2">
            @foreach ($sidebar as $menu)
                @php($href = \Illuminate\Support\Facades\Route::has($menu->route_or_feature_key) ? route($menu->route_or_feature_key) : '#')
                @php($active = request()->routeIs(\Illuminate\Support\Str::beforeLast($menu->route_or_feature_key, '.').'*') || request()->routeIs($menu->route_or_feature_key))
                <a href="{{ $href }}" @if ($active) aria-current="page" @endif
                    class="group relative flex h-10 items-center gap-3 rounded-lg px-3 text-sm transition-all duration-200 {{ $active ? 'bg-white/12 font-medium text-white shadow-[inset_0_1px_0_rgba(255,255,255,0.08)]' : 'text-white/70 hover:bg-white/8 hover:text-white hover:translate-x-0.5' }}">
                    @if ($active)
                        <span class="absolute inset-y-2.5 -left-3 w-1 rounded-r-full bg-secondary"></span>
                    @endif
                    <x-icon :name="$menu->icon ?? 'list'" class="transition-colors {{ $active ? 'text-secondary' : 'text-white/55 group-hover:text-white' }}" />
                    <span class="truncate">{{ $menu->label }}</span>
                </a>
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
