@extends('layouts.admin')

@section('title', 'Perangkat')

@section('content')
@php
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
    $tz = config('app.schedule_timezone');
    $typeChips = [
        '' => ['Semua', $counts->sum()],
        'primary' => ['Utama', (int) ($counts['primary'] ?? 0)],
        'backup' => ['Cadangan', (int) ($counts['backup'] ?? 0)],
    ];
@endphp

<x-page-header title="Perangkat" subtitle="HP yang terikat ke akun karyawan. Absen dari perangkat cadangan perlu disetujui; reset bila karyawan ganti HP." />

<div class="rise rise-1 mb-4 flex flex-wrap gap-2">
    @foreach ($typeChips as $value => [$label, $n])
        @php($on = ($filters['type'] ?? '') === $value)
        <a href="{{ route('devices.index', array_filter(['type' => $value, 'q' => $filters['q'] ?? null])) }}"
            class="inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 transition-colors {{ $on ? 'bg-primary text-white ring-primary' : 'bg-white ring-line hover:bg-primary-soft' }}">
            {{ $label }} <span class="font-semibold tabular-nums {{ $on ? 'text-white/80' : 'text-muted' }}">{{ $n }}</span>
        </a>
    @endforeach
</div>

<div class="card rise rise-2 overflow-hidden">
    <form method="GET" data-auto-filter class="flex items-center gap-2 border-b border-line p-3">
        @if (! empty($filters['type'])) <input type="hidden" name="type" value="{{ $filters['type'] }}"> @endif
        <label class="relative flex-1">
            <span class="sr-only">Cari</span>
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-faint">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            </span>
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari karyawan, NIP, atau nama HP" class="h-9 w-full rounded-lg border border-line pl-9 pr-3 text-sm">
        </label>
        <button type="submit" class="btn btn-secondary">Cari</button>
        <span class="text-sm tabular-nums text-muted">{{ $devices->total() }} perangkat</span>
    </form>

    <x-table :headers="[['label' => 'Perangkat'], ['label' => 'Pemilik'], ['label' => 'Tipe'], ['label' => 'Status'], ['label' => 'Terdaftar'], ['label' => 'Terakhir dipakai'], ['label' => '', 'align' => 'right']]">
        @forelse ($devices as $device)
            @php($last = $lastUsed[$device->id] ?? null)
            <tr>
                <td>
                    <div class="flex items-center gap-3">
                        <span class="icon-chip h-9 w-9 {{ $device->type === 'primary' ? 'bg-primary-soft text-primary' : 'bg-secondary-soft text-status-warn' }}">
                            <x-icon name="smartphone" :size="18" />
                        </span>
                        <div class="min-w-0">
                            <p class="font-medium text-neutral-dark">{{ $device->name ?: 'Perangkat tanpa nama' }}</p>
                            <p class="font-mono text-xs text-faint" title="{{ $device->device_uid }}">{{ \Illuminate\Support\Str::limit($device->device_uid, 13, '…') }}</p>
                        </div>
                    </div>
                </td>
                <td>
                    <div class="flex items-center gap-2">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary-soft text-[10px] font-semibold text-primary">{{ $initials($device->employee?->name ?? '?') }}</span>
                        <div class="min-w-0">
                            <p class="text-neutral-dark">{{ $device->employee?->name ?? 'Karyawan dihapus' }}</p>
                            <p class="text-xs text-muted">{{ $device->employee?->department?->name }}</p>
                        </div>
                    </div>
                </td>
                <td><x-badge :color="$device->type === 'primary' ? 'blue' : 'yellow'">{{ $device->type === 'primary' ? 'Utama' : 'Cadangan' }}</x-badge></td>
                <td><x-badge :color="$device->status === 'active' ? 'green' : 'gray'">{{ $device->status === 'active' ? 'Aktif' : 'Dicabut' }}</x-badge></td>
                <td class="whitespace-nowrap tabular-nums text-muted">{{ $device->registered_at?->timezone($tz)->locale('id')->translatedFormat('j M Y') ?? '-' }}</td>
                <td class="whitespace-nowrap text-muted">
                    {{-- check_in_at = jam dinding WIB pada kolom UTC --}}
                    {{ $last ? \Carbon\Carbon::parse($last, $tz)->locale('id')->diffForHumans() : 'Belum pernah' }}
                </td>
                <td class="text-right">
                    @can('devices.update')
                        <x-modal :title="'Reset perangkat '.$device->employee?->name" trigger="Reset" trigger-icon="trash" icon-only>
                            <p>{{ $device->name ?: 'Perangkat ini' }} dilepas dari akun {{ $device->employee?->name }}. Karyawan bisa mendaftarkan HP baru saat login berikutnya; riwayat absensi tidak terhapus.</p>
                            <x-slot:actions>
                                <form method="POST" action="{{ route('devices.destroy', $device) }}">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-danger">Reset perangkat</button>
                                </form>
                            </x-slot:actions>
                        </x-modal>
                    @endcan
                </td>
            </tr>
        @empty
            <x-empty-row colspan="7" icon="smartphone">{{ ! empty($filters['q']) ? 'Tidak ada perangkat yang cocok' : 'Belum ada perangkat terdaftar' }}</x-empty-row>
        @endforelse
    </x-table>
</div>

@if ($devices->hasPages())
    <div class="mt-4">{{ $devices->links() }}</div>
@endif
@endsection
