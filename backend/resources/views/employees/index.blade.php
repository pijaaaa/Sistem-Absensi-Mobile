@extends('layouts.admin')

@section('title', 'Karyawan')

@section('content')
<x-page-header title="Karyawan" subtitle="Data karyawan, akun login, dan status pendaftaran wajah.">
    @can('employees.create')
        <x-slot:actions>
            <a href="{{ route('employees.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Tambah karyawan</a>
        </x-slot:actions>
    @endcan
</x-page-header>

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <form method="GET" data-auto-filter class="flex flex-wrap items-center gap-2 border-b border-line p-3">
        <label class="relative min-w-56 flex-1">
            <span class="sr-only">Cari</span>
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-faint">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            </span>
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari nama, NIP, atau email"
                class="h-9 w-full rounded-lg border border-line pl-9 pr-3 text-sm">
        </label>
        <select name="department_id" class="h-9 rounded-lg border border-line px-3 text-sm" aria-label="Departemen">
            <option value="">Semua departemen</option>
            @foreach ($departments as $department)
                <option value="{{ $department->id }}" @selected(($filters['department_id'] ?? null) == $department->id)>{{ $department->name }}</option>
            @endforeach
        </select>
        <select name="role" class="h-9 rounded-lg border border-line px-3 text-sm" aria-label="Role">
            <option value="">Semua role</option>
            @foreach (['karyawan' => 'Karyawan', 'manager_department' => 'Manager Department', 'hr' => 'HR'] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['role'] ?? null) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="status" class="h-9 rounded-lg border border-line px-3 text-sm" aria-label="Status">
            <option value="">Semua status</option>
            <option value="aktif" @selected(($filters['status'] ?? null) === 'aktif')>Aktif</option>
            <option value="nonaktif" @selected(($filters['status'] ?? null) === 'nonaktif')>Nonaktif</option>
        </select>
        <button type="submit" class="btn btn-secondary">Terapkan</button>
        <span class="ml-auto text-sm tabular-nums text-muted">{{ $employees->total() }} karyawan</span>
    </form>

    <x-table :headers="[['label' => 'Nama'], ['label' => 'NIP'], ['label' => 'Departemen'], ['label' => 'Lokasi'], ['label' => 'Role'], ['label' => 'Wajah'], ['label' => 'Status'], ['label' => '', 'align' => 'right']]">
        @forelse ($employees as $employee)
            <tr>
                <td>
                    <p class="font-medium text-neutral-dark">{{ $employee->name }}</p>
                    <p class="text-xs text-muted">{{ $employee->user?->email }}</p>
                </td>
                <td class="whitespace-nowrap tabular-nums text-muted">{{ $employee->nip }}</td>
                <td class="whitespace-nowrap">{{ $employee->department?->name ?? '-' }}</td>
                <td class="min-w-40">{{ $employee->workLocation?->name ?? '-' }}</td>
                <td class="whitespace-nowrap">{{ $employee->user?->role?->label() }}</td>
                <td>
                    @if ($employee->face_templates_count > 0)
                        <x-badge color="green">Terdaftar</x-badge>
                    @else
                        <x-badge color="yellow">Belum</x-badge>
                    @endif
                </td>
                <td><x-badge :color="$employee->is_active ? 'green' : 'gray'">{{ $employee->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge></td>
                <td class="text-right">
                    <div class="flex justify-end gap-1">
                        @can('employees.update')
                            <a href="{{ route('employees.edit', $employee) }}" class="btn btn-sm btn-secondary w-8 px-0" title="Ubah" aria-label="Ubah {{ $employee->name }}"><x-icon name="pencil" :size="16" /></a>
                        @endcan
                        @can('employees.delete')
                            <x-modal :title="'Hapus ' . $employee->name" trigger="Hapus" trigger-icon="trash" icon-only>
                                <p>Data karyawan, akun login, dan seluruh riwayat absensinya akan dihapus permanen.</p>
                                <p class="mt-2">Untuk karyawan yang keluar, sebaiknya ubah statusnya menjadi nonaktif agar riwayat tetap tersimpan.</p>
                                <x-slot:actions>
                                    <form method="POST" action="{{ route('employees.destroy', $employee) }}">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-danger">Hapus karyawan</button>
                                    </form>
                                </x-slot:actions>
                            </x-modal>
                        @endcan
                    </div>
                </td>
            </tr>
        @empty
            <x-empty-row colspan="8" icon="users">
                {{ array_filter($filters) ? 'Tidak ada karyawan yang cocok dengan filter' : 'Belum ada karyawan' }}
            </x-empty-row>
        @endforelse
    </x-table>
</div>

@if ($employees->hasPages())
    <div class="mt-4">{{ $employees->links() }}</div>
@endif
@endsection
