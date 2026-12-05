@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
@php
    $active = max(1, $data['active']);
    $onTime = max(0, $data['hadir'] - $data['telat']);
    $leaveDetail = collect($data['leaveTypes'])->filter()->map(fn ($n, $type) => "$n $type")->implode(', ');
    // Komposisi hari ini; di hari libur sisa karyawan tidak wajib absen (abu-abu), bukan "belum absen".
    $segments = [
        ['label' => 'Tepat waktu', 'value' => $onTime, 'dot' => 'bg-status-ok'],
        ['label' => 'Telat', 'value' => $data['telat'], 'dot' => 'bg-status-warn'],
        ['label' => 'Cuti, izin, sakit, dinas', 'value' => $data['leave'], 'dot' => 'bg-status-off', 'note' => $leaveDetail],
        $data['isWorkday']
            ? ['label' => 'Belum absen', 'value' => $data['belum'], 'dot' => 'bg-status-bad']
            : ['label' => 'Tidak wajib absen', 'value' => $data['belum'], 'dot' => 'bg-line'],
    ];
    $queue = collect([
        ['key' => 'attendance_approval', 'label' => 'Absen perangkat cadangan', 'route' => 'attendance-approval.index', 'icon' => 'check-circle'],
        ['key' => 'leave_requests', 'label' => 'Pengajuan cuti manager', 'route' => 'leave-requests.index', 'icon' => 'file-text'],
        ['key' => 'attendance_corrections', 'label' => 'Koreksi absen manager', 'route' => 'attendance-corrections.index', 'icon' => 'clock'],
        ['key' => 'review', 'label' => 'Absensi perlu review', 'route' => 'review.index', 'icon' => 'flag'],
    ])->filter(fn ($q) => $data['pending'][$q['key']] > 0 && auth()->user()->can($q['key'].'.view'));
@endphp

<x-page-header :title="$now->locale('id')->translatedFormat('l, j F Y')"
    :subtitle="$data['holiday'] ? 'Tanggal merah: '.$data['holiday'] : ($data['isWorkday'] ? 'Hari kerja' : 'Hari libur')">
    <x-slot:actions>
        @can('attendance_reports.view')
            <a href="{{ route('reports.index') }}" class="btn btn-secondary"><x-icon name="bar-chart" :size="16" />Laporan</a>
        @endcan
        @can('employees.create')
            <a href="{{ route('employees.create') }}" class="btn btn-secondary"><x-icon name="plus" :size="16" />Tambah karyawan</a>
        @endcan
    </x-slot:actions>
</x-page-header>

@php
    $rate = round($data['hadir'] / $active * 100);
    $barColors = ['bg-status-ok' => 'bg-[#5fd39a]', 'bg-status-warn' => 'bg-secondary', 'bg-status-off' => 'bg-[#8fc3e6]', 'bg-status-bad' => 'bg-[#f08a7e]', 'bg-line' => 'bg-white/25'];
    $queueStyle = [
        'attendance_approval' => 'bg-status-info-soft text-status-info',
        'leave_requests' => 'bg-secondary-soft text-status-warn',
        'attendance_corrections' => 'bg-primary-soft text-primary',
        'review' => 'bg-status-bad-soft text-status-bad',
    ];
@endphp

<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    {{-- Sorotan utama: kehadiran hari ini di kartu hijau bergradasi --}}
    <section class="rise relative overflow-hidden rounded-xl bg-linear-to-br from-[#235846] via-primary to-[#143a2e] p-6 text-white shadow-[0_12px_32px_-12px_rgba(28,77,61,0.6)] sm:col-span-2">
        <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full border-[28px] border-white/5"></div>
        <div class="relative flex items-start justify-between gap-4">
            <div>
                <h3 class="text-sm font-medium text-white/70">Kehadiran hari ini</h3>
                <p class="mt-2 flex items-baseline gap-2">
                    <span class="text-5xl font-semibold tabular-nums tracking-tight" x-data="countUp({{ $data['hadir'] }})" x-text="n">{{ $data['hadir'] }}</span>
                    <span class="text-base text-white/70 tabular-nums">dari {{ $data['active'] }} karyawan</span>
                </p>
            </div>
            <span class="rounded-full bg-secondary px-3 py-1 text-sm font-semibold tabular-nums text-neutral-dark">{{ $rate }}%</span>
        </div>

        <div class="relative mt-6 flex h-2.5 overflow-hidden rounded-full bg-white/15" role="img"
            aria-label="{{ collect($segments)->map(fn ($s) => $s['label'].' '.$s['value'])->implode(', ') }}">
            @foreach ($segments as $s)
                @if ($s['value'] > 0)
                    <div class="{{ $barColors[$s['dot']] }} h-full border-r-2 border-primary/40 transition-[width] duration-700 last:border-r-0" style="width: {{ round($s['value'] / $active * 100, 2) }}%"></div>
                @endif
            @endforeach
        </div>

        <dl class="relative mt-4 grid grid-cols-2 gap-x-8 gap-y-2 text-sm">
            @foreach ($segments as $s)
                <div class="flex items-center gap-2">
                    <span class="status-dot {{ $barColors[$s['dot']] }}"></span>
                    <dt class="truncate text-white/70">{{ $s['label'] }}</dt>
                    <dd class="ml-auto font-semibold tabular-nums">{{ $s['value'] }}</dd>
                </div>
            @endforeach
        </dl>

        @can('attendance_monitoring.view')
            <a href="{{ route('attendance-monitoring.index') }}" class="relative mt-5 inline-flex items-center gap-1.5 rounded-lg bg-white/10 px-3 py-1.5 text-sm font-medium transition-colors hover:bg-white/20">
                <x-icon name="activity" :size="16" />Lihat monitoring
            </a>
        @endcan
    </section>

    @foreach ([
        ['label' => 'Telat', 'value' => $data['telat'], 'icon' => 'clock', 'chip' => 'bg-status-warn-soft text-status-warn',
            'note' => $data['hadir'] ? 'dari '.$data['hadir'].' yang hadir' : 'Belum ada yang hadir'],
        $data['isWorkday']
            ? ['label' => 'Belum absen', 'value' => $data['belum'], 'icon' => 'alert', 'chip' => 'bg-status-bad-soft text-status-bad',
                'note' => $leaveDetail ? 'Di luar '.$leaveDetail : 'Belum tercatat hari ini']
            : ['label' => 'Cuti, izin & dinas', 'value' => $data['leave'], 'icon' => 'calendar-days', 'chip' => 'bg-status-info-soft text-status-info',
                'note' => $leaveDetail ?: 'Hari libur, tidak wajib absen'],
    ] as $i => $stat)
        <section class="card card-hover rise rise-{{ $i + 1 }} flex flex-col p-5">
            <span class="icon-chip {{ $stat['chip'] }}"><x-icon :name="$stat['icon']" :size="20" /></span>
            <h3 class="mt-4 text-sm text-muted">{{ $stat['label'] }}</h3>
            <p class="mt-1 text-3xl font-semibold tabular-nums text-neutral-dark" x-data="countUp({{ $stat['value'] }})" x-text="n">{{ $stat['value'] }}</p>
            <p class="mt-auto pt-2 text-xs text-faint">{{ $stat['note'] }}</p>
        </section>
    @endforeach
</div>

<div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-3">
    {{-- Tren: grafik utama halaman --}}
    <section class="card rise rise-2 p-6 lg:col-span-2">
        <div class="flex items-baseline justify-between">
            <div>
                <h3 class="text-base font-semibold text-neutral-dark">Tren kehadiran</h3>
                <p class="text-xs text-muted">Jumlah hadir per hari kerja, 30 hari terakhir</p>
            </div>
            <span class="rounded-full bg-primary-soft px-2.5 py-1 text-xs font-medium tabular-nums text-primary">{{ $data['active'] }} karyawan aktif</span>
        </div>
        <div class="mt-4 h-64"><canvas id="trendChart"></canvas></div>
    </section>

    {{-- Perlu tindakan: hanya antrean yang berisi dan boleh dilihat --}}
    <section class="card rise rise-3 p-6">
        <div class="flex items-center justify-between">
            <h3 class="text-base font-semibold text-neutral-dark">Perlu tindakan</h3>
            @if ($queue->isNotEmpty())
                <span class="rounded-full bg-status-bad px-2 py-0.5 text-xs font-semibold tabular-nums text-white">{{ $queue->sum(fn ($q) => $data['pending'][$q['key']]) }}</span>
            @endif
        </div>
        <div class="mt-3 space-y-1">
            @forelse ($queue as $q)
                <a href="{{ route($q['route']) }}" class="group -mx-2 flex items-center gap-3 rounded-lg px-2 py-2 transition-colors hover:bg-surface">
                    <span class="icon-chip h-9 w-9 {{ $queueStyle[$q['key']] }}"><x-icon :name="$q['icon']" :size="18" /></span>
                    <span class="flex-1 text-sm text-neutral-dark">{{ $q['label'] }}</span>
                    <span class="text-sm font-semibold tabular-nums text-neutral-dark">{{ $data['pending'][$q['key']] }}</span>
                    <svg class="text-faint transition-transform group-hover:translate-x-0.5" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>
            @empty
                <div class="flex flex-col items-center gap-3 py-6 text-center">
                    <span class="icon-chip h-12 w-12 rounded-full bg-status-ok-soft text-status-ok"><x-icon name="check-circle" :size="22" /></span>
                    <p class="text-sm text-muted">Semua sudah diputuskan</p>
                </div>
            @endforelse
        </div>
    </section>

    <section class="card rise rise-3 p-6">
        @foreach (['perDepartment' => 'Per departemen', 'perLocation' => 'Per lokasi absen'] as $key => $title)
            <h3 class="text-base font-semibold text-neutral-dark {{ $loop->first ? '' : 'mt-6 border-t border-line pt-6' }}">{{ $title }}</h3>
            <ul class="mt-3 space-y-3">
                @forelse ($data[$key] as $row)
                    @php($pct = $row['total'] ? round($row['present'] / $row['total'] * 100) : 0)
                    <li>
                        <div class="flex items-baseline justify-between gap-3 text-sm">
                            <span class="truncate text-neutral-dark">{{ $row['name'] }}</span>
                            <span class="shrink-0 tabular-nums text-muted"><span class="font-semibold text-neutral-dark">{{ $row['present'] }}</span>/{{ $row['total'] }}</span>
                        </div>
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-surface">
                            <div class="h-full rounded-full bg-linear-to-r from-primary to-[#3f8f6f] transition-[width] duration-700" style="width: {{ $pct }}%"></div>
                        </div>
                    </li>
                @empty
                    <li class="text-sm text-faint">Belum ada data</li>
                @endforelse
            </ul>
        @endforeach
    </section>

    <section class="card rise rise-4 p-6 lg:col-span-2">
        <div class="flex items-baseline justify-between">
            <h3 class="text-base font-semibold text-neutral-dark">Aktivitas terbaru</h3>
            @can('audit_logs.view')
                <a href="{{ route('audit-logs.index') }}" class="text-sm font-medium text-primary hover:underline">Lihat semua</a>
            @endcan
        </div>
        <ul class="mt-3 space-y-1">
            @forelse ($data['activities'] as $activity)
                <li class="-mx-2 flex items-center gap-3 rounded-lg px-2 py-2 transition-colors hover:bg-surface">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary">
                        {{ \Illuminate\Support\Str::of($activity['actor'])->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('') }}
                    </span>
                    <p class="flex-1 text-sm"><span class="font-medium text-neutral-dark">{{ $activity['actor'] }}</span> <span class="text-muted">{{ $activity['summary'] }}</span></p>
                    <span class="shrink-0 text-xs text-faint">{{ $activity['created_at'] ? \Carbon\Carbon::parse($activity['created_at'])->locale('id')->diffForHumans() : '' }}</span>
                </li>
            @empty
                <li class="py-4 text-sm text-faint">Belum ada aktivitas</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        const trend = @json($data['trend']);
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        const label = (d) => `${parseInt(d.slice(8))} ${months[parseInt(d.slice(5, 7)) - 1]}`;
        const muted = '#8a978f';

        new Chart(document.getElementById('trendChart'), {
            type: 'line',
            data: {
                labels: trend.map(t => label(t.date)),
                datasets: [{
                    data: trend.map(t => t.total),
                    borderColor: '#1C4D3D',
                    backgroundColor: (ctx) => {
                        const { chartArea, ctx: c } = ctx.chart;
                        if (!chartArea) return 'rgba(28, 77, 61, 0.08)';
                        const g = c.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                        g.addColorStop(0, 'rgba(28, 77, 61, 0.22)');
                        g.addColorStop(1, 'rgba(28, 77, 61, 0)');
                        return g;
                    },
                    fill: true,
                    cubicInterpolationMode: 'monotone',
                    borderWidth: 2.5,
                    pointRadius: trend.map((_, i) => i === trend.length - 1 ? 5 : 0),
                    pointBackgroundColor: '#F59E0B',
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2,
                    pointHoverRadius: 5,
                }],
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: { displayColors: false, callbacks: { label: (c) => `${c.parsed.y} hadir` } },
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { color: muted, maxTicksLimit: 8, font: { size: 11 } } },
                    y: {
                        beginAtZero: true,
                        suggestedMax: {{ $data['active'] }},
                        grid: { color: '#eef2ef' },
                        border: { display: false },
                        ticks: { color: muted, precision: 0, font: { size: 11 } },
                    },
                },
            },
        });
    </script>
@endpush
