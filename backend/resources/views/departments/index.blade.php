@extends('layouts.admin')

@section('title', 'Departemen')

@section('content')
@php
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
@endphp
<x-page-header title="Departemen" subtitle="Manager tiap departemen menyetujui pengajuan cuti dan koreksi absen karyawannya.">
    @can('departments.create')
        <x-slot:actions>
            <a href="{{ route('departments.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" />Tambah departemen</a>
        </x-slot:actions>
    @endcan
</x-page-header>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
    @forelse ($departments as $i => $department)
        @php
            $present = (int) ($presentToday[$department->id] ?? 0);
            $pct = $department->employees_count ? round($present / $department->employees_count * 100) : 0;
            $deptManagers = $managers[$department->id] ?? [];
        @endphp
        <section class="card card-hover rise rise-{{ min($i + 1, 4) }} flex flex-col p-5">
            <div class="flex items-start justify-between gap-3">
                <span class="icon-chip bg-primary-soft text-primary"><x-icon name="building" :size="20" /></span>
                <div class="flex gap-1">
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
            </div>

            <h3 class="mt-4 text-lg font-semibold text-neutral-dark">{{ $department->name }}</h3>
            <div class="mt-1 flex items-center gap-2 text-sm text-muted">
                @if ($deptManagers)
                    <span class="flex -space-x-1.5">
                        @foreach (array_slice($deptManagers, 0, 3) as $manager)
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-secondary-soft text-[10px] font-semibold text-status-warn ring-2 ring-white" title="{{ $manager }}">{{ $initials($manager) }}</span>
                        @endforeach
                    </span>
                    <span class="truncate">{{ implode(', ', $deptManagers) }}</span>
                @else
                    <span class="inline-flex items-center gap-1.5 text-status-warn"><x-icon name="alert" :size="14" />Belum ada manager</span>
                @endif
            </div>

            <div class="mt-5 grid grid-cols-2 gap-3 border-t border-line pt-4">
                <div>
                    <p class="text-xs text-muted">Karyawan aktif</p>
                    @if ($department->employees_count > 0)
                        <a href="{{ route('employees.index', ['department_id' => $department->id]) }}" class="text-xl font-semibold tabular-nums text-primary hover:underline">{{ $department->employees_count }}</a>
                    @else
                        <p class="text-xl font-semibold tabular-nums text-faint">0</p>
                    @endif
                </div>
                <div>
                    <p class="text-xs text-muted">Hadir hari ini</p>
                    <p class="text-xl font-semibold tabular-nums text-neutral-dark">{{ $present }}<span class="text-sm font-normal text-faint">/{{ $department->employees_count }}</span></p>
                </div>
            </div>
            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-surface" title="{{ $pct }}% hadir">
                <div class="h-full rounded-full bg-linear-to-r from-primary to-[#3f8f6f] transition-[width] duration-700" style="width: {{ $pct }}%"></div>
            </div>
        </section>
    @empty
        <div class="card p-6 sm:col-span-2 xl:col-span-3">
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                <span class="icon-chip h-12 w-12 rounded-full bg-primary-soft text-primary"><x-icon name="building" :size="22" /></span>
                <p class="text-sm text-muted">Belum ada departemen</p>
            </div>
        </div>
    @endforelse
</div>
@endsection
