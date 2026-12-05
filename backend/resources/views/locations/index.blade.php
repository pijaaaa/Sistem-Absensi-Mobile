@extends('layouts.admin')

@section('title', 'Lokasi Absen')

@section('content')
<div class="mb-7 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <h2 class="text-xl font-semibold text-neutral-dark">Lokasi Absen</h2>
        <p class="mt-1 text-sm text-muted">Kelola lokasi dan batas area untuk proses absensi.</p>
    </div>
    @can('locations.create')
        <a href="{{ route('locations.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Tambah Lokasi</a>
    @endcan
</div>

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Nama'], ['label' => 'Mode'], ['label' => 'Detail'], ['label' => 'Karyawan'], ['label' => '', 'align' => 'right']]">
        @forelse ($locations as $location)
            <tr>
                <td class="px-4 py-2 font-medium text-neutral-dark">{{ $location->name }}</td>
                <td class="px-4 py-2">
                    <x-badge :color="['point' => 'blue', 'polygon' => 'green', 'off' => 'gray'][$location->mode]">
                        {{ $location->mode }}
                    </x-badge>
                </td>
                <td class="px-4 py-2 text-muted">
                    @if ($location->mode === 'point')
                        {{ $location->lat }}, {{ $location->lng }} · {{ $location->radius_m }} m
                    @elseif ($location->mode === 'polygon')
                        {{ count($location->polygon_json ?? []) }} titik
                    @else
                        Tanpa lokasi
                    @endif
                </td>
                <td class="px-4 py-2 font-semibold text-primary">{{ $location->employees_count }}</td>
                <td class="px-4 py-2 text-right">
                    <div class="flex flex-wrap justify-end gap-1">
                        @can('locations.update')<a href="{{ route('locations.edit', $location) }}" class="btn btn-sm btn-secondary"><x-icon name="pencil" :size="16" />Ubah</a>@endcan
                        @can('locations.delete')
                            <x-modal :title="'Hapus ' . $location->name" trigger="Hapus" trigger-icon="trash"><p class="text-sm text-muted">Yakin hapus lokasi ini?</p><x-slot:actions><form method="POST" action="{{ route('locations.destroy', $location) }}">@csrf @method('DELETE')<button class="btn btn-danger">Hapus</button></form></x-slot:actions></x-modal>
                        @endcan
                    </div>
                </td>
            </tr>
        @empty
            <x-empty-row colspan="5">Belum ada lokasi absen</x-empty-row>
        @endforelse
    </x-table>
</div>
@endsection
