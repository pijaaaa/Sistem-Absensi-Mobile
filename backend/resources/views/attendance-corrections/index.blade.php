@extends('layouts.admin')

@section('title', 'Koreksi Absen Manager')

@section('content')
@php
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
    $statusBadge = ['pending' => ['yellow', 'Menunggu'], 'approved' => ['green', 'Disetujui'], 'rejected' => ['red', 'Ditolak']];
@endphp

<x-page-header title="Koreksi Absen Manager" subtitle="Manager yang lupa absen masuk atau pulang mengajukan jam yang benar. Koreksi karyawan diputuskan manager-nya di aplikasi." />

<x-status-tabs :current="$status" :counts="$counts" route="attendance-corrections.index" />

<div class="space-y-3">
    @forelse ($corrections as $i => $correction)
        @php
            $isIn = $correction->type === 'check_in';
            [$badgeColor, $badgeLabel] = $statusBadge[$correction->status] ?? ['gray', $correction->status];
        @endphp
        <article class="card card-hover rise rise-{{ min($i + 2, 4) }} flex flex-col gap-4 p-5 md:flex-row md:items-start">
            {{-- Jam yang diajukan sebagai sorotan kartu --}}
            <div @class(['flex w-20 shrink-0 flex-col items-center justify-center rounded-lg py-2.5',
                'bg-status-info-soft text-status-info' => $isIn, 'bg-secondary-soft text-status-warn' => ! $isIn])>
                <span class="text-xl font-semibold tabular-nums">{{ substr($correction->time, 0, 5) }}</span>
                <span class="text-[11px] font-medium">{{ $isIn ? 'Masuk' : 'Pulang' }}</span>
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <h3 class="text-base font-semibold text-neutral-dark">Koreksi absen {{ $isIn ? 'masuk' : 'pulang' }}</h3>
                    <span class="text-sm text-muted">·</span>
                    <span class="text-sm text-neutral-dark">{{ $correction->date->locale('id')->translatedFormat('l, j M Y') }}</span>
                </div>
                <div class="mt-2 flex items-center gap-2 text-sm text-muted">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary-soft text-[10px] font-semibold text-primary">{{ $initials($correction->employee?->name ?? '?') }}</span>
                    <span class="font-medium text-neutral-dark">{{ $correction->employee?->name }}</span>
                    <span>· {{ $correction->employee?->department?->name }}</span>
                    <span>· diajukan {{ $correction->created_at?->locale('id')->diffForHumans() }}</span>
                </div>
                @if ($correction->reason)
                    <p class="mt-3 rounded-lg bg-surface px-3 py-2 text-sm text-neutral-dark">{{ $correction->reason }}</p>
                @endif
                @if ($correction->status !== 'pending')
                    <p class="mt-3 text-xs text-muted">
                        {{ $badgeLabel }} oleh {{ $correction->approver?->name ?? 'sistem' }} · {{ $correction->updated_at?->timezone(config('app.schedule_timezone'))->locale('id')->translatedFormat('j M Y, H:i') }}
                    </p>
                    @if ($correction->status === 'rejected' && $correction->rejection_reason)
                        <p class="mt-1 text-sm text-status-bad">Alasan: {{ $correction->rejection_reason }}</p>
                    @endif
                @endif
            </div>

            <div class="flex shrink-0 items-center gap-2 md:flex-col md:items-end">
                <x-badge :color="$badgeColor">{{ $badgeLabel }}</x-badge>
                @if ($correction->status === 'pending')
                    @can('attendance_corrections.approve')
                        <div class="flex gap-1 md:mt-2">
                            <x-reject-modal :id="'reject-correction-'.$correction->id" :action="route('attendance-corrections.reject', $correction)"
                                :title="'Tolak koreksi '.$correction->employee?->name" />
                            <form method="POST" action="{{ route('attendance-corrections.approve', $correction) }}">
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
                <p class="text-sm text-muted">{{ $status === 'pending' ? 'Tidak ada koreksi yang menunggu keputusan' : 'Tidak ada koreksi absen' }}</p>
            </div>
        </div>
    @endforelse
</div>
@endsection
