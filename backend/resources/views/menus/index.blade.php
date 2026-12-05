@extends('layouts.admin')

@section('title', 'Manajemen Menu')

@push('head')
    <style>
        .sortable-ghost { opacity: 0.35; }
        .sortable-chosen { box-shadow: 0 12px 28px -8px rgba(16, 36, 27, 0.3); }
        .sortable-drag { transform: rotate(1deg); }
    </style>
@endpush

@section('content')
{{-- Sprite ikon untuk pratinjau yang ikut berubah saat ikon dipilih --}}
<svg class="hidden" aria-hidden="true">
    @foreach (collect($icons)->merge($mobile->pluck('icon'))->filter()->unique() as $name)
        <symbol id="ico-{{ $name }}" viewBox="0 0 24 24"><x-icon :name="$name" :size="24" /></symbol>
    @endforeach
</svg>

<form method="POST" action="{{ route('menus.index') }}" x-data="menuBuilder" @submit="serialize()">
    @csrf
    <input type="hidden" name="layout" x-ref="layout">

    <x-page-header title="Manajemen Menu" subtitle="Seret ikon titik-titik untuk mengubah urutan, memindahkan menu ke grup lain, atau mengeluarkannya dari grup.">
        <x-slot:actions>
            <button type="submit" class="btn btn-primary"><x-icon name="check-circle" :size="16" />Simpan perubahan</button>
        </x-slot:actions>
    </x-page-header>

    @error('layout')
        <div class="mb-4 flex items-center gap-2.5 rounded-lg border border-status-bad/20 bg-status-bad-soft px-4 py-3 text-sm text-status-bad" role="alert">
            <x-icon name="alert" :size="18" />{{ $message }}
        </div>
    @enderror

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_420px]">
        <section class="card rise rise-1 p-5">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold text-neutral-dark">Sidebar web</h3>
                    <p class="text-xs text-muted">Grup tampil sebagai dropdown. Menu yang tidak aktif disembunyikan dari sidebar.</p>
                </div>
                <button type="button" @click="addGroup()" class="btn btn-sm btn-secondary"><x-icon name="plus" :size="16" />Tambah grup</button>
            </div>

            <div x-ref="webTop" class="space-y-2">
                @foreach ($top as $entry)
                    @if ($entry['type'] === 'menu')
                        @include('menus.partials.item', ['menu' => $entry['menu'], 'icons' => $icons])
                    @else
                        @include('menus.partials.group', [
                            'key' => 'g'.$entry['group']->id, 'label' => $entry['group']->label, 'icon' => $entry['group']->icon,
                            'items' => $entry['items'], 'icons' => $icons,
                        ])
                    @endif
                @endforeach
            </div>

            <template x-ref="groupTemplate">
                @include('menus.partials.group', ['key' => '', 'label' => '', 'icon' => 'list', 'items' => [], 'icons' => $icons])
            </template>
        </section>

        <section class="card rise rise-2 self-start p-5">
            <h3 class="text-base font-semibold text-neutral-dark">Menu aplikasi HP</h3>
            <p class="mb-4 text-xs text-muted">Urutan tab di aplikasi karyawan. Perubahan terlihat saat aplikasi memuat ulang menu.</p>
            <div x-ref="mobile" class="space-y-2">
                @foreach ($mobile as $menu)
                    @include('menus.partials.item', ['menu' => $menu, 'icons' => $icons, 'compact' => true])
                @endforeach
            </div>
        </section>
    </div>
</form>
@endsection
