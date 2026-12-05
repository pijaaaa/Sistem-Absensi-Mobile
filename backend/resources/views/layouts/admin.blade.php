@php
    $sidebar = app(\App\Support\Access\MenuService::class)->forRole(auth()->user()->role, 'web');
@endphp
@extends('layouts.app')

@section('body')
<div x-data="{ nav: false }" class="flex h-screen overflow-hidden bg-surface">
    {{-- Latar gelap saat menu dibuka di layar kecil --}}
    <div x-show="nav" x-transition.opacity @click="nav = false" class="fixed inset-0 z-30 bg-neutral-dark/40 lg:hidden" x-cloak></div>

    <aside :class="nav && 'translate-x-0!'"
        class="fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 -translate-x-full flex-col bg-primary text-white transition-transform duration-200 lg:static lg:translate-x-0">
        <div class="flex h-16 items-center justify-between px-5">
            <div class="leading-tight">
                <span class="text-base font-semibold">Absensi</span>
                <p class="text-xs text-white/50">Panel HR</p>
            </div>
            <button type="button" @click="nav = false" class="rounded-md p-1.5 text-white/70 hover:bg-white/10 lg:hidden" aria-label="Tutup menu">
                <x-icon name="x" />
            </button>
        </div>
        <nav class="min-h-0 flex-1 space-y-0.5 overflow-y-auto px-3 pb-6">
            @foreach ($sidebar as $menu)
                @php($href = \Illuminate\Support\Facades\Route::has($menu->route_or_feature_key) ? route($menu->route_or_feature_key) : '#')
                @php($active = request()->routeIs(\Illuminate\Support\Str::beforeLast($menu->route_or_feature_key, '.').'*') || request()->routeIs($menu->route_or_feature_key))
                <a href="{{ $href }}" @if ($active) aria-current="page" @endif
                    class="relative flex h-9 items-center gap-2.5 rounded-md px-3 text-sm transition-colors {{ $active ? 'bg-white/10 font-medium text-white' : 'text-white/70 hover:bg-white/5 hover:text-white' }}">
                    @if ($active)
                        <span class="absolute inset-y-2 left-0 w-0.5 rounded-full bg-secondary"></span>
                    @endif
                    <x-icon :name="$menu->icon ?? 'list'" class="{{ $active ? 'text-white' : 'text-white/60' }}" />
                    <span class="truncate">{{ $menu->label }}</span>
                </a>
            @endforeach
        </nav>
    </aside>

    <div class="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
        <header class="flex h-16 shrink-0 items-center justify-between gap-4 border-b border-line bg-white px-4 sm:px-6 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" @click="nav = true" class="-ml-1 rounded-md p-1.5 text-muted hover:bg-surface lg:hidden" aria-label="Buka menu">
                    <x-icon name="menu" :size="20" />
                </button>
                <h1 class="truncate text-base font-semibold text-neutral-dark">@yield('title', 'Admin')</h1>
            </div>
            <div class="flex items-center gap-1">
                <a href="{{ route('profile.edit') }}" class="flex h-9 items-center gap-2 rounded-md px-2.5 text-sm text-neutral-dark hover:bg-surface">
                    <x-icon name="user" :size="16" class="text-muted" />
                    <span class="hidden sm:inline">{{ auth()->user()->name }}</span>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex h-9 items-center gap-2 rounded-md px-2.5 text-sm text-muted hover:bg-surface hover:text-neutral-dark">
                        <x-icon name="log-out" :size="16" />
                        <span class="hidden sm:inline">Keluar</span>
                    </button>
                </form>
            </div>
        </header>

        <main class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
            <div class="mx-auto max-w-[1440px]">
                @if (session('status'))
                    <div class="mb-4 flex items-center gap-2 rounded-lg border border-line bg-white px-4 py-3 text-sm text-neutral-dark">
                        <span class="status-dot bg-status-ok"></span>{{ session('status') }}
                    </div>
                @endif
                @if (session('error'))
                    <div class="mb-4 flex items-center gap-2 rounded-lg border border-line bg-white px-4 py-3 text-sm text-neutral-dark" role="alert">
                        <span class="status-dot bg-status-bad"></span>{{ session('error') }}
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
