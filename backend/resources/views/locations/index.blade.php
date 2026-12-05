@extends('layouts.admin')

@section('title', 'Lokasi Absen')

@section('content')
@php($modes = ['point' => 'Titik + radius', 'polygon' => 'Area poligon', 'off' => 'Tanpa batas lokasi'])
<x-page-header title="Lokasi Absen" subtitle="Karyawan hanya bisa absen di dalam area lokasi absennya, kecuali saat dinas.">
    @can('locations.create')
        <x-slot:actions>
            <a href="{{ route('locations.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Tambah lokasi</a>
        </x-slot:actions>
    @endcan
</x-page-header>

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Nama'], ['label' => 'Batas area'], ['label' => 'Karyawan aktif', 'align' => 'right'], ['label' => '', 'align' => 'right']]">
        @forelse ($locations as $location)
            <tr>
                <td class="font-medium text-neutral-dark">{{ $location->name }}</td>
                <td>
                    <p class="text-neutral-dark">{{ $modes[$location->mode] ?? $location->mode }}</p>
                    <p class="text-xs tabular-nums text-muted">
                        @if ($location->mode === 'point')
                            Radius {{ $location->radius_m }} m dari
                            <a href="https://www.openstreetmap.org/?mlat={{ $location->lat }}&mlon={{ $location->lng }}#map=17/{{ $location->lat }}/{{ $location->lng }}"
                                target="_blank" rel="noopener" class="text-primary hover:underline">{{ number_format($location->lat, 5) }}, {{ number_format($location->lng, 5) }}</a>
                        @elseif ($location->mode === 'polygon')
                            {{ count($location->polygon_json ?? []) }} titik batas
                        @else
                            Absen bisa dari mana saja
                        @endif
                    </p>
                </td>
                <td class="text-right tabular-nums">
                    <span @class(['text-faint' => $location->employees_count === 0])>{{ $location->employees_count }}</span>
                </td>
                <td class="w-24 text-right">
                    <div class="flex justify-end gap-1">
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
                </td>
            </tr>
        @empty
            <x-empty-row colspan="4" icon="map-pin">Belum ada lokasi absen</x-empty-row>
        @endforelse
    </x-table>
</div>
@endsection
