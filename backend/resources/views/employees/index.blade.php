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

@php($quick = [
    ['label' => 'Semua', 'params' => [], 'count' => $stats['aktif'] + $stats['nonaktif'], 'tone' => 'bg-white text-neutral-dark ring-line'],
    ['label' => 'Aktif', 'params' => ['status' => 'aktif'], 'count' => $stats['aktif'], 'tone' => 'bg-status-ok-soft text-status-ok ring-status-ok/30'],
    ['label' => 'Nonaktif', 'params' => ['status' => 'nonaktif'], 'count' => $stats['nonaktif'], 'tone' => 'bg-status-off-soft text-muted ring-status-off/40'],
    ['label' => 'Belum daftar wajah', 'params' => ['status' => 'aktif', 'face' => 'belum'], 'count' => $stats['belum_wajah'], 'tone' => 'bg-status-warn-soft text-status-warn ring-status-warn/30'],
])
<div class="rise rise-1 mb-4 flex flex-wrap gap-2">
    @foreach ($quick as $chip)
        @php($on = collect($filters)->only(['status', 'face'])->filter()->all() == $chip['params'])
        <a href="{{ route('employees.index', $chip['params']) }}"
            class="inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-sm font-medium transition-shadow {{ $on ? 'bg-primary text-white ring-1 ring-primary' : $chip['tone'].' ring-1 hover:shadow-[0_2px_8px_-2px_rgba(16,36,27,0.2)]' }}">
            {{ $chip['label'] }} <span class="font-semibold tabular-nums {{ $on ? 'text-white/80' : '' }}">{{ $chip['count'] }}</span>
        </a>
    @endforeach
</div>

<div class="card rise rise-2 overflow-hidden">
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
        @if (! empty($filters['face']))
            <input type="hidden" name="face" value="{{ $filters['face'] }}">
        @endif
        <button type="submit" class="btn btn-secondary">Terapkan</button>
        <span class="ml-auto text-sm tabular-nums text-muted">{{ $employees->total() }} karyawan</span>
    </form>

    <x-table :headers="[['label' => 'Nama'], ['label' => 'NIP'], ['label' => 'Departemen'], ['label' => 'Lokasi'], ['label' => 'Role'], ['label' => 'Wajah'], ['label' => 'Status'], ['label' => '', 'align' => 'right']]">
        @forelse ($employees as $employee)
            <tr>
                <td>
                    <div class="flex items-center gap-3">
                        <span @class(['flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                            'bg-primary-soft text-primary' => $employee->is_active, 'bg-status-off-soft text-muted' => ! $employee->is_active])>
                            {{ \Illuminate\Support\Str::of($employee->name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('') }}
                        </span>
                        <div class="min-w-0">
                            <p class="font-medium text-neutral-dark">{{ $employee->name }}</p>
                            <p class="text-xs text-muted">{{ $employee->user?->email }}</p>
                        </div>
                    </div>
                </td>
                <td class="whitespace-nowrap tabular-nums text-muted">{{ $employee->nip }}</td>
                <td class="whitespace-nowrap">{{ $employee->department?->name ?? '-' }}</td>
                <td>{{ $employee->workLocation?->name ?? '-' }}</td>
                <td>{{ $employee->user?->role?->label() }}</td>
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
