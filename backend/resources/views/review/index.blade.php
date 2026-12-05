@extends('layouts.admin')

@section('title', 'Perlu Review')

@section('content')
@php
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
@endphp

<x-page-header title="Perlu Review" subtitle="Absensi yang tidak bisa dipastikan otomatis. Absen tetap dihitung hadir sampai ditandai tidak valid; yang tidak valid dihitung alfa." />

<x-status-tabs :current="$status" :counts="$counts" route="review.index"
    :tabs="['pending' => 'Belum diputuskan', 'valid' => 'Valid', 'invalid' => 'Tidak valid', 'all' => 'Semua']" />

<div class="grid gap-4 xl:grid-cols-2">
    @forelse ($attendances as $i => $attendance)
        <article class="card rise rise-{{ min($i + 2, 4) }} flex flex-col p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-soft text-sm font-semibold text-primary">{{ $initials($attendance->employee?->name ?? '?') }}</span>
                    <div class="min-w-0">
                        <h3 class="truncate text-base font-semibold text-neutral-dark">{{ $attendance->employee?->name }}</h3>
                        <p class="text-sm text-muted">{{ $attendance->employee?->department?->name }} · {{ $attendance->date->locale('id')->translatedFormat('l, j M Y') }}</p>
                    </div>
                </div>
                @if ($attendance->review_status === 'valid')
                    <x-badge color="green">Valid</x-badge>
                @elseif ($attendance->review_status === 'invalid')
                    <x-badge color="red">Tidak valid</x-badge>
                @else
                    <x-badge color="yellow">Belum diputuskan</x-badge>
                @endif
            </div>

            {{-- Alasan ditandai --}}
            @if ($reasons[$attendance->id] ?? [])
                <div class="mt-4 flex flex-wrap gap-1.5">
                    @foreach ($reasons[$attendance->id] as $reason)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-status-warn-soft px-2.5 py-1 text-xs font-medium text-status-warn">
                            <x-icon name="alert" :size="12" />{{ $reason }}
                        </span>
                    @endforeach
                </div>
            @endif

            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-lg bg-surface p-3">
                    <p class="text-xs text-muted">Masuk</p>
                    <p class="text-lg font-semibold tabular-nums">{{ $attendance->check_in_at?->format('H:i') ?? '--:--' }}</p>
                </div>
                <div class="rounded-lg bg-surface p-3">
                    <p class="text-xs text-muted">Pulang</p>
                    <p class="text-lg font-semibold tabular-nums">{{ $attendance->check_out_at?->format('H:i') ?? '--:--' }}</p>
                </div>
                <div class="rounded-lg bg-surface p-3">
                    <p class="text-xs text-muted">Kecocokan wajah</p>
                    @if ($attendance->face_score_server !== null)
                        @php($score = round($attendance->face_score_server * 100))
                        <p class="text-lg font-semibold tabular-nums">{{ $score }}%</p>
                    @else
                        <p class="text-lg font-semibold text-faint">-</p>
                    @endif
                </div>
                <div class="rounded-lg bg-surface p-3">
                    <p class="text-xs text-muted">Lokasi</p>
                    @if ($attendance->in_lat !== null)
                        <a href="https://www.openstreetmap.org/?mlat={{ $attendance->in_lat }}&mlon={{ $attendance->in_lng }}#map=17/{{ $attendance->in_lat }}/{{ $attendance->in_lng }}"
                            target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">
                            <x-icon name="map-pin" :size="14" />Lihat peta
                        </a>
                    @else
                        <p class="text-lg font-semibold text-faint">-</p>
                    @endif
                </div>
            </div>

            {{-- Foto saat absen --}}
            @if ($attendance->faceCaptures->isNotEmpty())
                <div class="mt-4 flex flex-wrap gap-3">
                    @foreach ($attendance->faceCaptures as $capture)
                        <figure class="text-xs text-muted">
                            @if ($capture->expires_at->isFuture())
                                <a href="{{ route('review.photo', $capture) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg ring-1 ring-line transition-shadow hover:ring-2 hover:ring-primary">
                                    <img src="{{ route('review.photo', $capture) }}" alt="Foto absen {{ $capture->type === 'in' ? 'masuk' : 'pulang' }}" class="h-28 w-28 bg-surface object-cover">
                                </a>
                            @else
                                <div class="flex h-28 w-28 items-center justify-center rounded-lg bg-surface text-center">Foto sudah dihapus</div>
                            @endif
                            <figcaption class="mt-1 text-center">{{ $capture->type === 'in' ? 'Masuk' : 'Pulang' }}</figcaption>
                        </figure>
                    @endforeach
                </div>
            @endif

            @if ($attendance->review_status)
                @if ($attendance->review_note)
                    <p class="mt-4 rounded-lg bg-surface px-3 py-2 text-sm">Catatan: {{ $attendance->review_note }}</p>
                @endif
            @else
                @can('review.update')
                    <form method="POST" action="{{ route('review.mark', $attendance) }}" class="mt-auto flex flex-wrap items-center gap-2 border-t border-line pt-4">
                        @csrf
                        <input type="text" name="review_note" placeholder="Catatan (opsional)" aria-label="Catatan review"
                            class="h-9 min-w-40 flex-1 rounded-lg border border-line px-3 text-sm">
                        <button name="review_status" value="invalid" class="btn btn-sm btn-ghost-danger"><x-icon name="x" :size="16" />Tidak valid</button>
                        <button name="review_status" value="valid" class="btn btn-sm btn-primary"><x-icon name="check-circle" :size="16" />Valid</button>
                    </form>
                @endcan
            @endif
        </article>
    @empty
        <div class="card p-6 xl:col-span-2">
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                <span class="icon-chip h-12 w-12 rounded-full bg-status-ok-soft text-status-ok"><x-icon name="check-circle" :size="22" /></span>
                <p class="text-sm text-muted">{{ $status === 'pending' ? 'Tidak ada absensi yang perlu ditinjau' : 'Tidak ada data' }}</p>
            </div>
        </div>
    @endforelse
</div>

@if ($attendances->hasPages())
    <div class="mt-4">{{ $attendances->links() }}</div>
@endif
@endsection
