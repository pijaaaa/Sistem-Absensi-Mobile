@extends('layouts.admin')

@section('title', 'Audit Log')

@section('content')
@php
    $tz = config('app.schedule_timezone');
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
    $byDay = $logs->getCollection()->groupBy(fn ($log) => $log->created_at->timezone($tz)->toDateString());
    // Warna titik linimasa per jenis aksi.
    $tone = fn ($action) => match (true) {
        str_contains($action, 'deleted'), str_contains($action, 'rejected'), str_contains($action, 'reset'), str_contains($action, 'cancelled') => 'bg-status-bad-soft text-status-bad',
        str_contains($action, 'approved'), $action === 'created', str_contains($action, 'enrolled') => 'bg-status-ok-soft text-status-ok',
        default => 'bg-status-info-soft text-status-info',
    };
    $hidden = ['created_at', 'updated_at', 'password', 'remember_token', 'id'];
    $fmt = fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_bool($v) ? ($v ? 'ya' : 'tidak') : (string) ($v ?? '–'));
@endphp

<x-page-header title="Audit Log" subtitle="Jejak setiap perubahan data: siapa, kapan, dan apa yang berubah." />

<form method="GET" data-auto-filter class="card rise rise-1 mb-4 flex flex-wrap items-end gap-2 p-3">
    <select name="actor_id" class="h-9 rounded-lg border border-line px-3 text-sm" aria-label="Pelaku">
        <option value="">Semua pelaku</option>
        @foreach ($actors as $actor)
            <option value="{{ $actor->id }}" @selected(request('actor_id') == $actor->id)>{{ $actor->name }}</option>
        @endforeach
    </select>
    <select name="action" class="h-9 rounded-lg border border-line px-3 text-sm" aria-label="Jenis aksi">
        <option value="">Semua aksi</option>
        @foreach ($actions as $value => $label)
            <option value="{{ $value }}" @selected(request('action') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <label class="text-xs text-muted">Dari
        <input type="date" name="from" value="{{ request('from') }}" class="mt-1 block h-9 rounded-lg border border-line px-2.5 text-sm">
    </label>
    <label class="text-xs text-muted">Sampai
        <input type="date" name="to" value="{{ request('to') }}" class="mt-1 block h-9 rounded-lg border border-line px-2.5 text-sm">
    </label>
    <button type="submit" class="btn btn-secondary">Terapkan</button>
    @if (request()->hasAny(['actor_id', 'action', 'from', 'to']))
        <a href="{{ route('audit-logs.index') }}" class="btn btn-sm text-muted hover:text-neutral-dark">Hapus filter</a>
    @endif
    <span class="ml-auto self-center text-sm tabular-nums text-muted">{{ $logs->total() }} aktivitas</span>
</form>

<div class="space-y-4">
    @forelse ($byDay as $day => $items)
        @php
            $date = \Carbon\Carbon::parse($day, $tz);
        @endphp
        <section class="card rise rise-2 overflow-hidden">
            <h3 class="border-b border-line bg-surface/70 px-5 py-2.5 text-sm font-medium text-neutral-dark">
                {{ $date->isToday() ? 'Hari ini' : ($date->isYesterday() ? 'Kemarin' : $date->locale('id')->translatedFormat('l, j F Y')) }}
            </h3>
            <ol class="divide-y divide-line">
                @foreach ($items as $log)
                    @php
                        $old = (array) ($log->old_json ?? []);
                        $new = (array) ($log->new_json ?? []);
                        $label = $new['name'] ?? $old['name'] ?? null;
                        $changes = collect(array_unique(array_merge(array_keys($old), array_keys($new))))
                            ->reject(fn ($k) => in_array($k, $hidden, true))
                            ->filter(fn ($k) => ($old[$k] ?? null) !== ($new[$k] ?? null))
                            ->values();
                    @endphp
                    <li x-data="{ open: false }" class="px-5 py-3 transition-colors hover:bg-primary-soft/30">
                        <div class="flex items-start gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-xs font-semibold {{ $tone($log->action) }}">
                                {{ $initials($log->actor?->name ?? 'Sistem') }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm">
                                    <span class="font-medium text-neutral-dark">{{ $log->actor?->name ?? 'Sistem' }}</span>
                                    <span class="text-muted">{{ $log->summary() }}</span>
                                    @if ($label)
                                        <span class="font-medium text-neutral-dark">{{ $label }}</span>
                                    @elseif ($log->entity_id)
                                        <span class="text-faint">#{{ $log->entity_id }}</span>
                                    @endif
                                </p>
                                @if ($changes->isNotEmpty())
                                    <button type="button" @click="open = !open" class="mt-1 inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline">
                                        <span x-text="open ? 'Sembunyikan rincian' : 'Lihat {{ $changes->count() }} perubahan'"></span>
                                    </button>
                                    <dl x-show="open" x-cloak x-transition.opacity class="mt-2 grid gap-1 rounded-lg bg-surface p-3 text-xs">
                                        @foreach ($changes->take(12) as $key)
                                            <div class="grid grid-cols-[8rem_1fr] gap-2">
                                                <dt class="truncate text-muted">{{ str_replace('_', ' ', $key) }}</dt>
                                                <dd class="min-w-0 break-words">
                                                    @if (array_key_exists($key, $old))
                                                        <span class="text-status-bad line-through decoration-status-bad/40">{{ \Illuminate\Support\Str::limit($fmt($old[$key]), 80) }}</span>
                                                        <span class="text-faint">→</span>
                                                    @endif
                                                    <span class="text-status-ok">{{ \Illuminate\Support\Str::limit($fmt($new[$key] ?? null), 80) }}</span>
                                                </dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                @endif
                            </div>
                            <time class="shrink-0 text-xs tabular-nums text-faint" datetime="{{ $log->created_at->timezone($tz)->toIso8601String() }}">
                                {{ $log->created_at->timezone($tz)->format('H:i') }}
                            </time>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    @empty
        <div class="card p-6">
            <div class="flex flex-col items-center gap-3 py-8 text-center">
                <span class="icon-chip h-12 w-12 rounded-full bg-primary-soft text-primary"><x-icon name="list" :size="22" /></span>
                <p class="text-sm text-muted">{{ request()->hasAny(['actor_id', 'action', 'from', 'to']) ? 'Tidak ada aktivitas yang cocok dengan filter' : 'Belum ada aktivitas' }}</p>
            </div>
        </div>
    @endforelse
</div>

@if ($logs->hasPages())
    <div class="mt-4">{{ $logs->links() }}</div>
@endif
@endsection
