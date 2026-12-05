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

<div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
    {{-- Kehadiran hari ini: satu bilah komposisi + legenda berpenanda titik status --}}
    <section class="rounded-lg border border-line bg-white p-6 lg:col-span-2">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h3 class="text-sm font-medium text-muted">Kehadiran hari ini</h3>
                <p class="mt-2 flex items-baseline gap-2">
                    <span class="text-4xl font-semibold tabular-nums text-neutral-dark">{{ $data['hadir'] }}</span>
                    <span class="text-base text-muted tabular-nums">dari {{ $data['active'] }} karyawan</span>
                </p>
            </div>
            @can('attendance_monitoring.view')
                <a href="{{ route('attendance-monitoring.index') }}" class="btn btn-sm btn-secondary">Monitoring</a>
            @endcan
        </div>

        <div class="mt-6 flex h-3 overflow-hidden rounded-full bg-surface" role="img"
            aria-label="{{ collect($segments)->map(fn ($s) => $s['label'].' '.$s['value'])->implode(', ') }}">
            @foreach ($segments as $s)
                @if ($s['value'] > 0)
                    <div class="{{ $s['dot'] }} h-full border-r-2 border-white last:border-r-0" style="width: {{ round($s['value'] / $active * 100, 2) }}%"></div>
                @endif
            @endforeach
        </div>

        <dl class="mt-5 grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-4">
            @foreach ($segments as $s)
                <div>
                    <dt class="flex items-center gap-2 text-xs text-muted"><span class="status-dot {{ $s['dot'] }}"></span>{{ $s['label'] }}</dt>
                    <dd class="mt-1 text-xl font-semibold tabular-nums text-neutral-dark">{{ $s['value'] }}</dd>
                    @if (! empty($s['note']))
                        <dd class="text-xs text-faint">{{ $s['note'] }}</dd>
                    @endif
                </div>
            @endforeach
        </dl>
    </section>

    {{-- Perlu tindakan: hanya antrean yang berisi dan boleh dilihat --}}
    <section class="rounded-lg border border-line bg-white p-6">
        <h3 class="text-sm font-medium text-muted">Perlu tindakan</h3>
        @forelse ($queue as $q)
            <a href="{{ route($q['route']) }}" class="-mx-2 mt-2 flex items-center gap-3 rounded-md px-2 py-2 hover:bg-surface">
                <x-icon :name="$q['icon']" class="text-muted" />
                <span class="flex-1 text-sm text-neutral-dark">{{ $q['label'] }}</span>
                <span class="text-sm font-semibold tabular-nums text-neutral-dark">{{ $data['pending'][$q['key']] }}</span>
            </a>
        @empty
            <div class="mt-6 flex flex-col items-center gap-2 py-4 text-center text-muted">
                <x-icon name="check-circle" :size="24" class="text-status-ok" />
                <p class="text-sm">Tidak ada yang menunggu keputusan</p>
            </div>
        @endforelse
    </section>

    {{-- Tren: grafik utama halaman --}}
    <section class="rounded-lg border border-line bg-white p-6 lg:col-span-2">
        <div class="flex items-baseline justify-between">
            <h3 class="text-sm font-medium text-muted">Hadir per hari kerja, 30 hari terakhir</h3>
            <span class="text-xs text-faint tabular-nums">{{ $data['active'] }} karyawan aktif</span>
        </div>
        <div class="mt-4 h-64"><canvas id="trendChart"></canvas></div>
    </section>

    <section class="rounded-lg border border-line bg-white p-6">
        @foreach (['perDepartment' => 'Per departemen', 'perLocation' => 'Per lokasi absen'] as $key => $title)
            <h3 class="text-sm font-medium text-muted {{ $loop->first ? '' : 'mt-6 border-t border-line pt-6' }}">{{ $title }}</h3>
            <ul class="mt-3 space-y-3">
                @forelse ($data[$key] as $row)
                    <li>
                        <div class="flex items-baseline justify-between gap-3 text-sm">
                            <span class="truncate text-neutral-dark">{{ $row['name'] }}</span>
                            <span class="shrink-0 tabular-nums text-muted">{{ $row['present'] }}/{{ $row['total'] }}</span>
                        </div>
                        <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-surface">
                            <div class="h-full rounded-full bg-primary" style="width: {{ $row['total'] ? round($row['present'] / $row['total'] * 100) : 0 }}%"></div>
                        </div>
                    </li>
                @empty
                    <li class="text-sm text-faint">Belum ada data</li>
                @endforelse
            </ul>
        @endforeach
    </section>

    <section class="rounded-lg border border-line bg-white p-6 lg:col-span-3">
        <div class="flex items-baseline justify-between">
            <h3 class="text-sm font-medium text-muted">Aktivitas terbaru</h3>
            @can('audit_logs.view')
                <a href="{{ route('audit-logs.index') }}" class="text-sm text-primary hover:underline">Lihat semua</a>
            @endcan
        </div>
        <ul class="mt-3 divide-y divide-line">
            @forelse ($data['activities'] as $activity)
                <li class="flex items-baseline justify-between gap-4 py-2.5 text-sm">
                    <p><span class="font-medium text-neutral-dark">{{ $activity['actor'] }}</span> <span class="text-muted">{{ $activity['summary'] }}</span></p>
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
                    backgroundColor: 'rgba(28, 77, 61, 0.06)',
                    fill: true,
                    cubicInterpolationMode: 'monotone',
                    borderWidth: 2,
                    pointRadius: trend.map((_, i) => i === trend.length - 1 ? 4 : 0),
                    pointBackgroundColor: '#1C4D3D',
                    pointHoverRadius: 4,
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
