@extends('layouts.admin')

@section('title', 'Tanggal Merah')

@section('content')
<div class="mb-7 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <h2 class="text-xl font-semibold text-neutral-dark">Tanggal Merah</h2>
        <p class="mt-1 text-sm text-muted">Kelola hari libur dan tanggal merah perusahaan.</p>
    </div>
    <form method="GET" data-auto-filter class="flex flex-wrap items-end gap-2">
        <div>
            <label class="mb-1.5 block text-xs font-medium text-primary/60">Tahun</label>
            <input type="number" name="year" value="{{ $year }}" class="w-28 rounded-lg border border-line px-3 py-2.5 text-sm">
        </div>
        <div>
            <label class="mb-1.5 block text-xs font-medium text-primary/60">Cari</label>
            <input type="search" name="search" value="{{ $search }}" placeholder="Nama hari libur" class="w-48 rounded-lg border border-line px-3 py-2.5 text-sm">
        </div>
    </form>
</div>

@can('holidays.create')
    <form method="POST" action="{{ route('holidays.store') }}" class="mb-5 flex flex-wrap items-end gap-4 rounded-lg border border-line bg-white p-5">
        @csrf
        <div>
            <label class="mb-1.5 block text-xs font-medium text-primary/60">Tanggal</label>
            <input type="date" name="date" class="rounded-lg border border-line px-3 py-2 text-sm">
            @error('date') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="mb-1.5 block text-xs font-medium text-primary/60">Nama Hari Libur</label>
            <input type="text" name="name" class="rounded-lg border border-line px-3 py-2 text-sm">
            @error('name') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
        </div>
        <button class="btn btn-primary"><x-icon name="plus" :size="16" />Tambah Tanggal</button>
    </form>
@endcan

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Tanggal'], ['label' => 'Nama'], ['label' => '', 'align' => 'right']]">
        @forelse ($holidays as $holiday)
            <tr>
                <td class="px-4 py-2 font-medium text-primary">{{ $holiday->date->format('d M Y') }}</td>
                <td class="px-4 py-2 font-semibold text-neutral-dark">{{ $holiday->name }}</td>
                <td class="px-4 py-2 text-right">
                    @can('holidays.delete')
                        <x-modal :title="'Hapus ' . $holiday->name" trigger="Hapus" trigger-icon="trash"><p class="text-sm text-muted">Yakin hapus tanggal merah ini?</p><x-slot:actions><form method="POST" action="{{ route('holidays.destroy', $holiday) }}">@csrf @method('DELETE')<button class="btn btn-danger">Hapus</button></form></x-slot:actions></x-modal>
                    @endcan
                </td>
            </tr>
        @empty
            <x-empty-row colspan="3">Belum ada tanggal merah tahun ini</x-empty-row>
        @endforelse
    </x-table>
</div>
@endsection
