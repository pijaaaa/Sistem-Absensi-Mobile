@extends('layouts.admin')

@section('title', 'Karyawan')

@section('content')
<div class="mb-7 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <h2 class="text-xl font-semibold text-neutral-dark">Karyawan</h2>
        <p class="mt-1 text-sm text-muted">Kelola data, role, dan status karyawan.</p>
    </div>
    @can('employees.create')
        <a href="{{ route('employees.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Tambah Karyawan</a>
    @endcan
</div>

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Nama'], ['label' => 'NIP'], ['label' => 'Departemen'], ['label' => 'Lokasi'], ['label' => 'Role'], ['label' => 'Status'], ['label' => '', 'align' => 'right']]">
        @forelse ($employees as $employee)
            <tr>
                <td class="px-4 py-2 font-medium text-neutral-dark">{{ $employee->name }}</td>
                <td class="px-4 py-2 text-muted">{{ $employee->nip }}</td>
                <td class="px-4 py-2">{{ $employee->department?->name }}</td>
                <td class="px-4 py-2">{{ $employee->workLocation?->name }}</td>
                <td class="px-4 py-2">{{ $employee->user?->role?->label() }}</td>
                <td class="px-4 py-2">
                    <x-badge :color="$employee->is_active ? 'green' : 'gray'">{{ $employee->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge>
                </td>
                <td class="px-4 py-2 text-right">
                    <div class="flex flex-wrap justify-end gap-1">
                        @can('employees.update')
                            <a href="{{ route('employees.edit', $employee) }}" class="btn btn-sm btn-secondary"><x-icon name="pencil" :size="16" />Ubah</a>
                        @endcan
                        @can('employees.delete')
                            <x-modal :title="'Hapus ' . $employee->name" trigger="Hapus" trigger-icon="trash">
                                <p class="text-sm text-muted">Yakin hapus karyawan ini? Akun login ikut terhapus.</p>
                                <x-slot:actions>
                                    <form method="POST" action="{{ route('employees.destroy', $employee) }}">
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
            <x-empty-row colspan="7">Belum ada karyawan</x-empty-row>
        @endforelse
    </x-table>
</div>

<div class="mt-4">{{ $employees->links() }}</div>
@endsection
