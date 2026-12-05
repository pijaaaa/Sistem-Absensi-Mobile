@extends('layouts.admin')

@section('title', 'Tanggal Merah')

@section('content')
@php
    $byMonth = $holidays->groupBy(fn ($h) => $h->date->month);
    $upcoming = $holidays->filter(fn ($h) => $h->date->gte($today))->count();
    $weekend = $holidays->filter(fn ($h) => $h->date->isWeekend())->count();
@endphp
<x-page-header title="Tanggal Merah" subtitle="Hari libur nasional dan cuti bersama. Karyawan tidak wajib absen dan tidak ditandai alfa di tanggal ini.">
    <x-slot:actions>
        <div class="flex items-center rounded-lg border border-line bg-white shadow-[0_1px_2px_rgba(16,36,27,0.04)]">
            <a href="{{ route('holidays.index', ['year' => $year - 1]) }}" class="flex h-9 w-9 items-center justify-center text-muted transition-colors hover:bg-primary-soft hover:text-primary" aria-label="Tahun sebelumnya">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </a>
            <span class="border-x border-line px-4 text-sm font-semibold tabular-nums">{{ $year }}</span>
            <a href="{{ route('holidays.index', ['year' => $year + 1]) }}" class="flex h-9 w-9 items-center justify-center text-muted transition-colors hover:bg-primary-soft hover:text-primary" aria-label="Tahun berikutnya">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </a>
        </div>
    </x-slot:actions>
</x-page-header>

<div class="grid gap-4 lg:grid-cols-3">
    <div class="space-y-4">
        {{-- Libur berikutnya --}}
        <section class="rise relative overflow-hidden rounded-xl bg-linear-to-br from-[#235846] via-primary to-[#143a2e] p-5 text-white shadow-[0_12px_32px_-12px_rgba(28,77,61,0.6)]">
            <div class="pointer-events-none absolute -right-10 -top-10 h-36 w-36 rounded-full border-[20px] border-white/5"></div>
            <p class="relative text-sm text-white/70">Libur berikutnya</p>
            @if ($next)
                @php($days = (int) $today->diffInDays($next->date))
                <p class="relative mt-2 text-lg font-semibold">{{ $next->name }}</p>
                <p class="relative text-sm text-white/80">{{ $next->date->locale('id')->translatedFormat('l, j F Y') }}</p>
                <span class="relative mt-3 inline-flex rounded-full bg-secondary px-3 py-1 text-sm font-semibold text-neutral-dark">
                    {{ $days === 0 ? 'Hari ini' : ($days === 1 ? 'Besok' : $days.' hari lagi') }}
                </span>
            @else
                <p class="relative mt-2 text-sm text-white/80">Belum ada tanggal merah yang akan datang</p>
            @endif
        </section>

        <section class="card rise rise-1 grid grid-cols-3 divide-x divide-line">
            @foreach ([['Total', $holidays->count()], ['Akan datang', $upcoming], ['Akhir pekan', $weekend]] as [$label, $value])
                <div class="p-4 text-center">
                    <p class="text-2xl font-semibold tabular-nums text-neutral-dark">{{ $value }}</p>
                    <p class="text-xs text-muted">{{ $label }}</p>
                </div>
            @endforeach
        </section>

        @can('holidays.create')
            <form method="POST" action="{{ route('holidays.store') }}" class="card rise rise-2 p-5">
                @csrf
                <h3 class="mb-4 text-base font-semibold text-neutral-dark">Tambah tanggal merah</h3>
                <x-form-field name="date" label="Tanggal" type="date" />
                <x-form-field name="name" label="Nama hari libur" />
                <button class="btn btn-primary w-full"><x-icon name="plus" :size="16" />Tambah</button>
            </form>
        @endcan
    </div>

    <section class="card rise rise-2 lg:col-span-2">
        <form method="GET" data-auto-filter class="flex items-center gap-2 border-b border-line p-3">
            <input type="hidden" name="year" value="{{ $year }}">
            <label class="relative flex-1">
                <span class="sr-only">Cari</span>
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-faint">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                </span>
                <input type="search" name="search" value="{{ $search }}" placeholder="Cari nama hari libur" class="h-9 w-full rounded-lg border border-line pl-9 pr-3 text-sm">
            </label>
            <button type="submit" class="btn btn-secondary">Cari</button>
        </form>

        @forelse ($byMonth as $month => $items)
            <div>
                <h3 class="bg-surface/70 px-5 py-2 text-xs font-medium text-muted">{{ $items->first()->date->locale('id')->translatedFormat('F') }}</h3>
                <ul class="divide-y divide-line">
                    @foreach ($items as $holiday)
                        @php($past = $holiday->date->lt($today))
                        <li class="flex items-center gap-4 px-5 py-3 transition-colors hover:bg-primary-soft/40">
                            <div @class(['flex h-12 w-12 shrink-0 flex-col items-center justify-center rounded-lg leading-none',
                                'bg-status-bad-soft text-status-bad' => ! $past, 'bg-status-off-soft text-muted' => $past])>
                                <span class="text-lg font-semibold tabular-nums">{{ $holiday->date->day }}</span>
                                <span class="text-[10px] font-medium">{{ $holiday->date->locale('id')->translatedFormat('M') }}</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p @class(['truncate text-sm font-medium', 'text-neutral-dark' => ! $past, 'text-muted' => $past])>{{ $holiday->name }}</p>
                                <p class="text-xs text-muted">
                                    {{ $holiday->date->locale('id')->translatedFormat('l') }}
                                    @if ($holiday->date->isWeekend()) · jatuh di akhir pekan @endif
                                    @if ($past) · sudah lewat @endif
                                </p>
                            </div>
                            @can('holidays.delete')
                                <x-modal :title="'Hapus ' . $holiday->name" trigger="Hapus" trigger-icon="trash" icon-only>
                                    <p>{{ $holiday->date->locale('id')->translatedFormat('l, j F Y') }} akan kembali menjadi hari kerja biasa.</p>
                                    <x-slot:actions>
                                        <form method="POST" action="{{ route('holidays.destroy', $holiday) }}">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-danger">Hapus tanggal merah</button>
                                        </form>
                                    </x-slot:actions>
                                </x-modal>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <div class="flex flex-col items-center gap-3 px-5 py-14 text-center">
                <span class="icon-chip h-12 w-12 rounded-full bg-primary-soft text-primary"><x-icon name="calendar" :size="22" /></span>
                <p class="text-sm text-muted">{{ $search !== '' ? 'Tidak ada tanggal merah yang cocok' : 'Belum ada tanggal merah di '.$year }}</p>
            </div>
        @endforelse
    </section>
</div>
@endsection
