@extends('layouts.admin')

@section('title', 'Approval Kehadiran')

@section('content')
@php
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
@endphp

<x-page-header title="Approval Kehadiran" subtitle="Absen masuk dari perangkat cadangan (bukan HP utama karyawan) perlu disetujui sebelum dihitung hadir." />

<div class="space-y-3">
    @forelse ($attendances as $i => $attendance)
        @php($late = $attendance->late_minutes > 0 && $attendance->late_level !== 'green')
        <article class="card card-hover rise rise-{{ min($i + 1, 4) }} flex flex-col gap-4 p-5 md:flex-row md:items-center">
            <div class="flex w-20 shrink-0 flex-col items-center justify-center rounded-lg bg-status-info-soft py-2.5 text-status-info">
                <span class="text-xl font-semibold tabular-nums">{{ $attendance->check_in_at?->format('H:i') ?? '--:--' }}</span>
                <span class="text-[11px] font-medium">Masuk</span>
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="flex h-7 w-7 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary">{{ $initials($attendance->employee?->name ?? '?') }}</span>
                    <h3 class="text-base font-semibold text-neutral-dark">{{ $attendance->employee?->name }}</h3>
                    <span class="text-sm text-muted">· {{ $attendance->employee?->department?->name }}</span>
                </div>
                <p class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
                    <span>{{ $attendance->date->locale('id')->translatedFormat('l, j M Y') }}</span>
                    <span class="inline-flex items-center gap-1.5"><x-icon name="smartphone" :size="14" />Perangkat cadangan</span>
                    @if ($late)
                        <x-badge color="yellow">Telat {{ $attendance->late_minutes }} menit</x-badge>
                    @endif
                    @if ($attendance->is_offline)
                        <x-badge color="gray">Offline</x-badge>
                    @endif
                    @if ($attendance->face_score_server !== null)
                        <span>Kecocokan wajah {{ round($attendance->face_score_server * 100) }}%</span>
                    @endif
                </p>
            </div>

            @can('attendance_approval.approve')
                <div class="flex shrink-0 gap-1">
                    <x-modal :title="'Tolak absen '.$attendance->employee?->name" trigger="Tolak" trigger-icon="x">
                        <p>Absen ini tidak akan dihitung hadir, dan karyawan mendapat notifikasi bahwa absennya ditolak.</p>
                        <x-slot:actions>
                            <form method="POST" action="{{ route('attendance-approval.reject', $attendance) }}">
                                @csrf
                                <button class="btn btn-danger">Tolak absen</button>
                            </form>
                        </x-slot:actions>
                    </x-modal>
                    <form method="POST" action="{{ route('attendance-approval.approve', $attendance) }}">
                        @csrf
                        <button class="btn btn-sm btn-primary"><x-icon name="check-circle" :size="16" />Setujui</button>
                    </form>
                </div>
            @endcan
        </article>
    @empty
        <div class="card p-6">
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                <span class="icon-chip h-12 w-12 rounded-full bg-status-ok-soft text-status-ok"><x-icon name="check-circle" :size="22" /></span>
                <p class="text-sm text-muted">Tidak ada absen perangkat cadangan yang menunggu persetujuan</p>
            </div>
        </div>
    @endforelse
</div>

@if ($attendances->hasPages())
    <div class="mt-4">{{ $attendances->links() }}</div>
@endif
@endsection
