@extends('layouts.admin')

@section('title', 'Monitoring Absensi')

@section('content')
@php
    $statuses = \App\Http\Controllers\Web\AttendanceMonitoringController::STATUSES;
    $chip = [
        'green' => 'bg-status-ok-soft text-status-ok ring-status-ok/30',
        'yellow' => 'bg-status-warn-soft text-status-warn ring-status-warn/30',
        'blue' => 'bg-status-info-soft text-status-info ring-status-info/30',
        'red' => 'bg-status-bad-soft text-status-bad ring-status-bad/30',
        'gray' => 'bg-status-off-soft text-muted ring-status-off/40',
    ];
    $query = fn ($d) => array_filter(['date' => $d, 'department_id' => $departmentId]);
    $present = ($counts['hadir'] ?? 0) + ($counts['telat'] ?? 0) + ($counts['menunggu'] ?? 0);
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
@endphp

<div x-data="{ q: '', status: '' }">
    <x-page-header :title="$day->locale('id')->translatedFormat('l, j F Y')"
        :subtitle="$holiday ? 'Tanggal merah: '.$holiday : ($isWorkday ? 'Hari kerja' : 'Hari libur') . ' · ' . $present . ' dari ' . $rows->count() . ' karyawan hadir'">
        <x-slot:actions>
            <div class="flex items-center rounded-lg border border-line bg-white shadow-[0_1px_2px_rgba(16,36,27,0.04)]">
                <a href="{{ route('attendance-monitoring.index', $query($day->copy()->subDay()->toDateString())) }}" class="flex h-9 w-9 items-center justify-center text-muted transition-colors hover:bg-primary-soft hover:text-primary" title="Hari sebelumnya" aria-label="Hari sebelumnya">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                </a>
                <form method="GET" data-auto-filter class="border-x border-line">
                    @if ($departmentId) <input type="hidden" name="department_id" value="{{ $departmentId }}"> @endif
                    <input type="date" name="date" value="{{ $day->toDateString() }}" aria-label="Tanggal" class="h-9 border-0 bg-transparent px-2 text-sm shadow-none! focus:ring-0">
                </form>
                <a href="{{ route('attendance-monitoring.index', $query($day->copy()->addDay()->toDateString())) }}" class="flex h-9 w-9 items-center justify-center text-muted transition-colors hover:bg-primary-soft hover:text-primary" title="Hari berikutnya" aria-label="Hari berikutnya">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>
            </div>
            @if ($day->toDateString() !== $today)
                <a href="{{ route('attendance-monitoring.index', $query(null)) }}" class="btn btn-secondary">Hari ini</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    {{-- Ringkasan status: klik untuk menyaring daftar --}}
    <div class="rise rise-1 mb-4 flex flex-wrap gap-2">
        <button type="button" @click="status = ''"
            :class="status === '' ? 'bg-primary text-white ring-primary' : 'bg-white text-neutral-dark ring-line hover:bg-primary-soft'"
            class="inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 transition-colors">
            Semua <span class="tabular-nums opacity-80">{{ $rows->count() }}</span>
        </button>
        @foreach ($statuses as $key => [$label, $color])
            @if (($counts[$key] ?? 0) > 0)
                <button type="button" @click="status = status === '{{ $key }}' ? '' : '{{ $key }}'"
                    :class="status === '{{ $key }}' ? 'ring-2' : 'ring-1 ring-transparent hover:ring-current/30'"
                    class="inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-sm font-medium transition-shadow {{ $chip[$color] }}">
                    {{ $label }} <span class="font-semibold tabular-nums">{{ $counts[$key] }}</span>
                </button>
            @endif
        @endforeach
    </div>

    <div class="rise rise-2 card mb-4 flex flex-wrap items-center gap-2 p-3">
        <label class="relative min-w-56 flex-1">
            <span class="sr-only">Cari</span>
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-faint">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            </span>
            <input type="search" x-model="q" placeholder="Cari nama atau NIP" class="h-9 w-full rounded-lg border border-line pl-9 pr-3 text-sm">
        </label>
        <form method="GET" data-auto-filter>
            <input type="hidden" name="date" value="{{ $day->toDateString() }}">
            <select name="department_id" class="h-9 rounded-lg border border-line px-3 text-sm" aria-label="Departemen">
                <option value="">Semua departemen</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected($departmentId == $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="grid gap-4 lg:grid-cols-2 2xl:grid-cols-3">
        @forelse ($groups as $department => $members)
            @php
                $deptPresent = $members->whereIn('status', ['hadir', 'telat', 'menunggu'])->count();
                $pct = $members->count() ? round($deptPresent / $members->count() * 100) : 0;
            @endphp
            <section class="card rise rise-3 flex flex-col overflow-hidden"
                x-show="{{ \Illuminate\Support\Js::from($members->map(fn ($r) => [$r['status'], \Illuminate\Support\Str::lower($r['name'].' '.$r['nip'])])->values()) }}.some(([s, t]) => (status === '' || status === s) && (q === '' || t.includes(q.toLowerCase())))">
                <header class="border-b border-line p-5">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-base font-semibold text-neutral-dark">{{ $department }}</h3>
                        <span class="text-sm tabular-nums text-muted"><span class="font-semibold text-neutral-dark">{{ $deptPresent }}</span>/{{ $members->count() }} hadir</span>
                    </div>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-surface">
                        <div class="h-full rounded-full bg-linear-to-r from-primary to-[#3f8f6f] transition-[width] duration-700" style="width: {{ $pct }}%"></div>
                    </div>
                </header>
                <ul class="divide-y divide-line">
                    @foreach ($members as $row)
                        @php([$label, $color] = $statuses[$row['status']])
                        <li x-show="(status === '' || status === '{{ $row['status'] }}') && (q === '' || {{ \Illuminate\Support\Js::from(\Illuminate\Support\Str::lower($row['name'].' '.$row['nip'])) }}.includes(q.toLowerCase()))"
                            class="flex items-center gap-3 px-5 py-3 transition-colors hover:bg-primary-soft/40">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary">{{ $initials($row['name']) }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-neutral-dark">{{ $row['name'] }}</p>
                                <p class="truncate text-xs text-muted">
                                    {{ $row['nip'] }}
                                    @if ($row['note']) · {{ $row['note'] }} @endif
                                    @if ($row['offline']) · Offline @endif
                                    @if ($row['dinas']) · Dinas @endif
                                </p>
                            </div>
                            @if ($row['in'])
                                <span class="hidden shrink-0 text-sm tabular-nums text-neutral-dark sm:inline">
                                    {{ $row['in'] }} <span class="text-faint">→</span> <span @class(['text-faint' => ! $row['out']])>{{ $row['out'] ?? '--:--' }}</span>
                                </span>
                            @endif
                            <x-badge :color="$color">{{ $label }}</x-badge>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <div class="card p-6 lg:col-span-2 2xl:col-span-3">
                <div class="flex flex-col items-center gap-3 py-8 text-center">
                    <span class="icon-chip h-12 w-12 rounded-full bg-primary-soft text-primary"><x-icon name="users" :size="22" /></span>
                    <p class="text-sm text-muted">Tidak ada karyawan aktif di filter ini</p>
                </div>
            </div>
        @endforelse
    </div>
</div>
@endsection
