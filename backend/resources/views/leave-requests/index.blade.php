@extends('layouts.admin')

@section('title', 'Pengajuan Manager')

@section('content')
@php
    $leaveService = app(\App\Services\LeaveRequestService::class);
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
    $types = [
        'cuti' => ['Cuti', 'bg-status-info-soft text-status-info', 'calendar-days'],
        'sakit' => ['Sakit', 'bg-status-bad-soft text-status-bad', 'activity'],
        'izin' => ['Izin', 'bg-status-warn-soft text-status-warn', 'file-text'],
        'dinas' => ['Dinas', 'bg-primary-soft text-primary', 'map-pin'],
    ];
    $statusBadge = ['pending' => ['yellow', 'Menunggu'], 'approved' => ['green', 'Disetujui'], 'rejected' => ['red', 'Ditolak']];
@endphp

<x-page-header title="Pengajuan Manager" subtitle="Cuti, sakit, izin, dan dinas yang diajukan manager departemen. Pengajuan karyawan diputuskan manager-nya di aplikasi." />

<x-status-tabs :current="$status" :counts="$counts" route="leave-requests.index" />

<div class="space-y-3">
    @forelse ($requests as $i => $request)
        @php
            [$typeLabel, $typeTone, $typeIcon] = $types[$request->type] ?? [ucfirst($request->type), 'bg-status-off-soft text-muted', 'file-text'];
            $days = $leaveService->workingDays($request->start_date, $request->end_date);
            [$badgeColor, $badgeLabel] = $statusBadge[$request->status] ?? ['gray', $request->status];
            $range = $request->start_date->equalTo($request->end_date)
                ? $request->start_date->locale('id')->translatedFormat('j M Y')
                : $request->start_date->locale('id')->translatedFormat('j M').' – '.$request->end_date->locale('id')->translatedFormat('j M Y');
        @endphp
        <article class="card card-hover rise rise-{{ min($i + 2, 4) }} flex flex-col gap-4 p-5 md:flex-row md:items-start">
            <span class="icon-chip {{ $typeTone }}"><x-icon :name="$typeIcon" :size="20" /></span>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h3 class="text-base font-semibold text-neutral-dark">{{ $typeLabel }}</h3>
                    <span class="text-sm text-muted">·</span>
                    <span class="text-sm tabular-nums text-neutral-dark">{{ $range }}</span>
                    <span class="rounded-full bg-surface px-2 py-0.5 text-xs tabular-nums text-muted">{{ $days }} hari kerja</span>
                </div>

                <div class="mt-2 flex items-center gap-2 text-sm text-muted">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary-soft text-[10px] font-semibold text-primary">{{ $initials($request->employee?->name ?? '?') }}</span>
                    <span class="font-medium text-neutral-dark">{{ $request->employee?->name }}</span>
                    <span>· {{ $request->employee?->department?->name }}</span>
                    <span>· diajukan {{ $request->created_at?->locale('id')->diffForHumans() }}</span>
                </div>

                @if ($request->reason)
                    <p class="mt-3 rounded-lg bg-surface px-3 py-2 text-sm text-neutral-dark">{{ $request->reason }}</p>
                @endif

                @if ($request->attachment_path)
                    <a href="{{ route('leave-requests.attachment', $request) }}" target="_blank" rel="noopener"
                        class="mt-3 inline-flex items-center gap-2 rounded-lg border border-line px-3 py-1.5 text-sm text-primary transition-colors hover:bg-primary-soft">
                        <x-icon name="file-text" :size="16" />Lihat lampiran
                    </a>
                @endif

                @if ($request->status !== 'pending')
                    <p class="mt-3 text-xs text-muted">
                        {{ $badgeLabel }} oleh {{ $request->approver?->name ?? 'sistem' }} · {{ $request->updated_at?->timezone(config('app.schedule_timezone'))->locale('id')->translatedFormat('j M Y, H:i') }}
                    </p>
                    @if ($request->status === 'rejected' && $request->rejection_reason)
                        <p class="mt-1 text-sm text-status-bad">Alasan: {{ $request->rejection_reason }}</p>
                    @endif
                @endif
            </div>

            <div class="flex shrink-0 items-center gap-2 md:flex-col md:items-end">
                <x-badge :color="$badgeColor">{{ $badgeLabel }}</x-badge>
                @if ($request->status === 'pending')
                    @can('leave_requests.approve')
                        <div class="flex gap-1 md:mt-2">
                            <x-reject-modal :id="'reject-leave-'.$request->id" :action="route('leave-requests.reject', $request)"
                                :title="'Tolak pengajuan '.strtolower($typeLabel).' '.$request->employee?->name" />
                            <form method="POST" action="{{ route('leave-requests.approve', $request) }}">
                                @csrf
                                <button class="btn btn-sm btn-primary"><x-icon name="check-circle" :size="16" />Setujui</button>
                            </form>
                        </div>
                    @endcan
                @endif
            </div>
        </article>
    @empty
        <div class="card p-6">
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                <span class="icon-chip h-12 w-12 rounded-full bg-status-ok-soft text-status-ok"><x-icon name="check-circle" :size="22" /></span>
                <p class="text-sm text-muted">{{ $status === 'pending' ? 'Tidak ada pengajuan yang menunggu keputusan' : 'Tidak ada pengajuan' }}</p>
            </div>
        </div>
    @endforelse
</div>
@endsection
