@extends('layouts.admin')

@section('title', 'Departemen')

@section('content')
<x-page-header title="Departemen" subtitle="Kelola departemen dan lihat jumlah karyawan di tiap departemen.">
    @can('departments.create')
        <x-slot:actions>
            <a href="{{ route('departments.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Tambah Departemen</a>
        </x-slot:actions>
    @endcan
</x-page-header>

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Nama'], ['label' => 'Jumlah Karyawan'], ['label' => '', 'align' => 'right']]">
        @forelse ($departments as $department)
            <tr>
                <td class="px-4 py-2">{{ $department->name }}</td>
                <td class="px-4 py-2">{{ $department->employees_count }}</td>
                <td class="px-4 py-2 text-right">
                    <div class="flex flex-wrap justify-end gap-1">
                        @can('departments.update')
                            <a href="{{ route('departments.edit', $department) }}" class="btn btn-sm btn-secondary"><x-icon name="pencil" :size="16" />Ubah</a>
                        @endcan
                        @can('departments.delete')
                            <x-modal :title="'Hapus ' . $department->name" trigger="Hapus" trigger-icon="trash">
                                <p class="text-sm text-muted">Yakin hapus department ini?</p>
                                <x-slot:actions>
                                    <form method="POST" action="{{ route('departments.destroy', $department) }}">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-danger">Hapus</button>
                                    </form>
                                </x-slot:actions>
                            </x-modal>
                        @endcan
                    </div>
                </td>
            </tr>
        @empty
            <x-empty-row colspan="3">Belum ada departemen</x-empty-row>
        @endforelse
    </x-table>
</div>
@endsection
