@extends('layouts.admin')

@section('title', 'Lokasi Absen')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" defer></script>
@endpush

@section('content')
@php
    $modes = [
        'point' => ['Titik + radius', 'bg-status-info-soft text-status-info'],
        'polygon' => ['Area poligon', 'bg-status-ok-soft text-status-ok'],
        'off' => ['Tanpa batas lokasi', 'bg-status-off-soft text-muted'],
    ];
@endphp
<x-page-header title="Lokasi Absen" subtitle="Karyawan hanya bisa absen di dalam area lokasi absennya, kecuali saat dinas.">
    @can('locations.create')
        <x-slot:actions>
            <a href="{{ route('locations.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Tambah lokasi</a>
        </x-slot:actions>
    @endcan
</x-page-header>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
    @forelse ($locations as $i => $location)
        @php([$modeLabel, $modeTone] = $modes[$location->mode] ?? $modes['off'])
        <section class="card card-hover rise rise-{{ min($i + 1, 4) }} flex flex-col overflow-hidden">
            {{-- Peta mini (tidak interaktif) untuk mengenali lokasi sekilas --}}
            <div class="relative h-40 bg-surface">
                @if ($location->mode === 'off')
                    <div class="flex h-full flex-col items-center justify-center gap-2 text-muted">
                        <span class="icon-chip h-12 w-12 rounded-full bg-white text-faint shadow-sm"><x-icon name="map-pin" :size="22" /></span>
                        <p class="text-xs">Absen bisa dari mana saja</p>
                    </div>
                @else
                    <div class="mini-map h-full w-full"
                        data-mode="{{ $location->mode }}"
                        data-lat="{{ $location->lat }}" data-lng="{{ $location->lng }}" data-radius="{{ $location->radius_m }}"
                        data-polygon='@json($location->polygon_json ?? [])'></div>
                @endif
                <span class="absolute left-3 top-3 z-[500] inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium shadow-sm {{ $modeTone }}">
                    <x-icon name="map-pin" :size="14" />{{ $modeLabel }}
                </span>
            </div>

            <div class="flex flex-1 flex-col p-5">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="text-base font-semibold text-neutral-dark">{{ $location->name }}</h3>
                    <div class="flex shrink-0 gap-1">
                        @can('locations.update')
                            <a href="{{ route('locations.edit', $location) }}" class="btn btn-sm btn-secondary w-8 px-0" title="Ubah" aria-label="Ubah {{ $location->name }}"><x-icon name="pencil" :size="16" /></a>
                        @endcan
                        @can('locations.delete')
                            @if ($location->all_employees_count > 0)
                                <span class="btn btn-sm w-8 cursor-not-allowed px-0 text-faint" title="Masih ada karyawan di lokasi ini"><x-icon name="trash" :size="16" /></span>
                            @else
                                <x-modal :title="'Hapus ' . $location->name" trigger="Hapus" trigger-icon="trash" icon-only>
                                    <p>Lokasi ini belum dipakai karyawan mana pun dan akan dihapus.</p>
                                    <x-slot:actions>
                                        <form method="POST" action="{{ route('locations.destroy', $location) }}">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-danger">Hapus lokasi</button>
                                        </form>
                                    </x-slot:actions>
                                </x-modal>
                            @endif
                        @endcan
                    </div>
                </div>
                <p class="mt-1 text-sm tabular-nums text-muted">
                    @if ($location->mode === 'point')
                        Radius {{ $location->radius_m }} m dari
                        <a href="https://www.openstreetmap.org/?mlat={{ $location->lat }}&mlon={{ $location->lng }}#map=17/{{ $location->lat }}/{{ $location->lng }}"
                            target="_blank" rel="noopener" class="text-primary hover:underline">{{ number_format($location->lat, 5) }}, {{ number_format($location->lng, 5) }}</a>
                    @elseif ($location->mode === 'polygon')
                        {{ count($location->polygon_json ?? []) }} titik batas area
                    @else
                        Tanpa pemeriksaan lokasi
                    @endif
                </p>
                <div class="mt-auto flex items-center gap-2 border-t border-line pt-4 text-sm">
                    <x-icon name="users" :size="16" class="text-muted" />
                    <span class="font-semibold tabular-nums text-neutral-dark">{{ $location->employees_count }}</span>
                    <span class="text-muted">karyawan aktif</span>
                </div>
            </div>
        </section>
    @empty
        <div class="card p-6 sm:col-span-2 xl:col-span-3">
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                <span class="icon-chip h-12 w-12 rounded-full bg-primary-soft text-primary"><x-icon name="map-pin" :size="22" /></span>
                <p class="text-sm text-muted">Belum ada lokasi absen</p>
            </div>
        </div>
    @endforelse
</div>
@endsection

@push('scripts')
    <script>
        window.addEventListener('load', () => {
            if (typeof L === 'undefined') return; // peta gagal dimuat: kartu tetap berfungsi tanpa peta
            document.querySelectorAll('.mini-map').forEach((el) => {
                const map = L.map(el, {
                    zoomControl: false, attributionControl: false, dragging: false, scrollWheelZoom: false,
                    doubleClickZoom: false, boxZoom: false, keyboard: false, touchZoom: false,
                });
                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);
                const style = { color: '#1C4D3D', weight: 2, fillColor: '#1C4D3D', fillOpacity: 0.15 };
                const polygon = JSON.parse(el.dataset.polygon || '[]');
                let shape;
                if (el.dataset.mode === 'polygon' && polygon.length >= 3) {
                    shape = L.polygon(polygon.map(p => [p[0], p[1]]), style).addTo(map);
                } else {
                    const center = [parseFloat(el.dataset.lat), parseFloat(el.dataset.lng)];
                    map.setView(center, 16); // lingkaran butuh posisi awal sebelum batasnya bisa dihitung
                    shape = L.circle(center, { ...style, radius: parseFloat(el.dataset.radius) || 100 }).addTo(map);
                    L.circleMarker(center, { radius: 5, color: '#fff', weight: 2, fillColor: '#F59E0B', fillOpacity: 1 }).addTo(map);
                }
                map.fitBounds(shape.getBounds(), { padding: [24, 24], maxZoom: 17 });
            });
        });
    </script>
@endpush
