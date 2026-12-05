@extends('layouts.admin')

@section('title', 'Laporan Absensi')

@section('content')
@php
    $tz = config('app.schedule_timezone');
    $now = now($tz);
    $keep = array_filter(['department_id' => $filters['department_id'] ?? null, 'location_id' => $filters['location_id'] ?? null]);
    $presets = [
        'Bulan ini' => [$now->copy()->startOfMonth(), $now->copy()],
        'Bulan lalu' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
        '7 hari terakhir' => [$now->copy()->subDays(6), $now->copy()],
        'Tahun ini' => [$now->copy()->startOfYear(), $now->copy()],
    ];
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
    $leaveTotal = $totals['cuti'] + $totals['sakit'] + $totals['izin'] + $totals['dinas'];
@endphp

<x-page-header title="Laporan Absensi"
    :subtitle="'Rekap '.$from->locale('id')->translatedFormat('j M Y').' – '.$to->locale('id')->translatedFormat('j M Y')">
    @can('attendance_reports.export')
        <x-slot:actions>
            <a href="{{ route('reports.export', ['format' => 'excel'] + $filters) }}" class="btn btn-secondary"><x-icon name="file-text" :size="16" />Ekspor Excel</a>
            <a href="{{ route('reports.export', ['format' => 'pdf'] + $filters) }}" class="btn btn-primary"><x-icon name="file-text" :size="16" />Ekspor PDF</a>
        </x-slot:actions>
    @endcan
</x-page-header>

{{-- Ringkasan periode --}}
<div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ([
        ['Hari hadir', $totals['hadir'], 'check-circle', 'bg-status-ok-soft text-status-ok', 'Total hari hadir semua karyawan'],
        ['Telat', $totals['telat'], 'clock', 'bg-status-warn-soft text-status-warn', 'Di luar batas toleransi'],
        ['Alfa', $totals['alfa'], 'alert', 'bg-status-bad-soft text-status-bad', 'Tanpa absen & tanpa izin'],
        ['Cuti, sakit, izin, dinas', $leaveTotal, 'calendar-days', 'bg-status-info-soft text-status-info',
            "{$totals['cuti']} cuti · {$totals['sakit']} sakit · {$totals['izin']} izin · {$totals['dinas']} dinas"],
    ] as $i => [$label, $value, $icon, $tone, $note])
        <section class="card rise rise-{{ $i + 1 }} flex items-center gap-4 p-5">
            <span class="icon-chip {{ $tone }}"><x-icon :name="$icon" :size="20" /></span>
            <div class="min-w-0">
                <p class="text-sm text-muted">{{ $label }}</p>
                <p class="text-2xl font-semibold tabular-nums text-neutral-dark" x-data="countUp({{ $value }})" x-text="n">{{ $value }}</p>
                <p class="truncate text-xs text-faint">{{ $note }}</p>
            </div>
        </section>
    @endforeach
</div>

<div class="card rise rise-3 overflow-hidden">
    <div class="flex flex-wrap items-end gap-3 border-b border-line p-4">
        <div class="flex flex-wrap gap-1.5">
            @foreach ($presets as $label => [$pFrom, $pTo])
                @php($on = $from->toDateString() === $pFrom->toDateString() && $to->toDateString() === $pTo->toDateString())
                <a href="{{ route('reports.index', ['from' => $pFrom->toDateString(), 'to' => $pTo->toDateString()] + $keep) }}"
                    class="rounded-full px-3 py-1.5 text-sm font-medium ring-1 transition-colors {{ $on ? 'bg-primary text-white ring-primary' : 'bg-white ring-line hover:bg-primary-soft' }}">{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" data-auto-filter class="ml-auto flex flex-wrap items-end gap-2">
            <label class="text-xs text-muted">Dari
                <input type="date" name="from" value="{{ $from->toDateString() }}" class="mt-1 block h-9 rounded-lg border border-line px-2.5 text-sm">
            </label>
            <label class="text-xs text-muted">Sampai
                <input type="date" name="to" value="{{ $to->toDateString() }}" class="mt-1 block h-9 rounded-lg border border-line px-2.5 text-sm">
            </label>
            <select name="department_id" class="h-9 rounded-lg border border-line px-3 text-sm" aria-label="Departemen">
                <option value="">Semua departemen</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected(($filters['department_id'] ?? null) == $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
            <select name="location_id" class="h-9 rounded-lg border border-line px-3 text-sm" aria-label="Lokasi">
                <option value="">Semua lokasi</option>
                @foreach ($locations as $location)
                    <option value="{{ $location->id }}" @selected(($filters['location_id'] ?? null) == $location->id)>{{ $location->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-secondary">Terapkan</button>
        </form>
    </div>

    <x-table :headers="[['label' => 'Karyawan'], ['label' => 'Lokasi'], ['label' => 'Hadir', 'align' => 'right'], ['label' => 'Telat', 'align' => 'right'], ['label' => 'Alfa', 'align' => 'right'], ['label' => 'Cuti', 'align' => 'right'], ['label' => 'Sakit', 'align' => 'right'], ['label' => 'Izin', 'align' => 'right'], ['label' => 'Dinas', 'align' => 'right']]">
        @forelse ($recap as $employee)
            @php($s = $employee->stats)
            <tr>
                <td>
                    <div class="flex items-center gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary">{{ $initials($employee->name) }}</span>
                        <div class="min-w-0">
                            <p class="font-medium text-neutral-dark">{{ $employee->name }}</p>
                            <p class="text-xs text-muted">{{ $employee->nip }} · {{ $employee->department?->name }}</p>
                        </div>
                    </div>
                </td>
                <td class="text-muted">{{ $employee->workLocation?->name }}</td>
                <td @class(['text-right tabular-nums', 'font-semibold text-status-ok' => $s['hadir'] > 0, 'text-faint' => $s['hadir'] === 0])>{{ $s['hadir'] }}</td>
                <td @class(['text-right tabular-nums', 'font-semibold text-status-warn' => $s['telat'] > 0, 'text-faint' => $s['telat'] === 0])>{{ $s['telat'] }}</td>
                <td @class(['text-right tabular-nums', 'font-semibold text-status-bad' => $s['alfa'] > 0, 'text-faint' => $s['alfa'] === 0])>{{ $s['alfa'] }}</td>
                @foreach (['cuti', 'sakit', 'izin', 'dinas'] as $key)
                    <td @class(['text-right tabular-nums', 'text-neutral-dark' => $s[$key] > 0, 'text-faint' => $s[$key] === 0])>{{ $s[$key] }}</td>
                @endforeach
            </tr>
        @empty
            <x-empty-row colspan="9" icon="bar-chart">Tidak ada karyawan untuk filter ini</x-empty-row>
        @endforelse
    </x-table>
</div>

@if ($recap->hasPages())
    <div class="mt-4">{{ $recap->links() }}</div>
@endif
@endsection
