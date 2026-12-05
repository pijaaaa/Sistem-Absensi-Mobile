@extends('layouts.admin')

@section('title', 'Departemen')

@section('content')
<x-page-header title="Departemen" subtitle="Departemen menentukan manager yang menyetujui pengajuan karyawan.">
    @can('departments.create')
        <x-slot:actions>
            <a href="{{ route('departments.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Tambah departemen</a>
        </x-slot:actions>
    @endcan
</x-page-header>

<div class="max-w-3xl overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Nama'], ['label' => 'Karyawan aktif', 'align' => 'right'], ['label' => '', 'align' => 'right']]">
        @forelse ($departments as $department)
            <tr>
                <td class="font-medium text-neutral-dark">{{ $department->name }}</td>
                <td class="text-right tabular-nums">
                    @if ($department->employees_count > 0)
                        <a href="{{ route('employees.index', ['department_id' => $department->id]) }}" class="text-primary hover:underline">{{ $department->employees_count }}</a>
                    @else
                        <span class="text-faint">0</span>
                    @endif
                </td>
                <td class="w-24 text-right">
                    <div class="flex justify-end gap-1">
                        @can('departments.update')
                            <a href="{{ route('departments.edit', $department) }}" class="btn btn-sm btn-secondary w-8 px-0" title="Ubah" aria-label="Ubah {{ $department->name }}"><x-icon name="pencil" :size="16" /></a>
                        @endcan
                        @can('departments.delete')
                            @if ($department->all_employees_count > 0)
                                <span class="btn btn-sm w-8 cursor-not-allowed px-0 text-faint" title="Masih ada karyawan di departemen ini"><x-icon name="trash" :size="16" /></span>
                            @else
                                <x-modal :title="'Hapus ' . $department->name" trigger="Hapus" trigger-icon="trash" icon-only>
                                    <p>Departemen ini belum dipakai karyawan mana pun dan akan dihapus.</p>
                                    <x-slot:actions>
                                        <form method="POST" action="{{ route('departments.destroy', $department) }}">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-danger">Hapus departemen</button>
                                        </form>
                                    </x-slot:actions>
                                </x-modal>
                            @endif
                        @endcan
                    </div>
                </td>
            </tr>
        @empty
            <x-empty-row colspan="3" icon="building">Belum ada departemen</x-empty-row>
        @endforelse
    </x-table>
</div>
@endsection
