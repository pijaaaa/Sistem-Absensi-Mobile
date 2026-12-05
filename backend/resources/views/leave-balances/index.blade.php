@extends('layouts.admin')

@section('title', 'Jatah Cuti')

@section('content')
@php
    $initials = fn ($name) => \Illuminate\Support\Str::of($name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
    $rows = $employees->map(function ($employee) use ($balances, $defaultQuota) {
        $balance = $balances->get($employee->id);
        $quota = $balance?->quota ?? $defaultQuota;
        $used = $balance?->used ?? 0;

        return ['employee' => $employee, 'balance' => $balance, 'quota' => $quota, 'used' => $used, 'left' => max(0, $quota - $used)];
    });
    $totalUsed = $rows->sum('used');
    $exhausted = $rows->filter(fn ($r) => $r['left'] === 0)->count();
    $custom = $rows->filter(fn ($r) => $r['balance'] && $r['balance']->quota !== $defaultQuota)->count();
@endphp

<x-page-header title="Jatah Cuti" subtitle="Kuota cuti tahunan. Karyawan tanpa jatah khusus mengikuti jatah default; sakit, izin, dan dinas tidak memotong kuota.">
    <x-slot:actions>
        <div class="flex items-center rounded-lg border border-line bg-white shadow-[0_1px_2px_rgba(16,36,27,0.04)]">
            <a href="{{ route('leave-quota.index', ['year' => $year - 1]) }}" class="flex h-9 w-9 items-center justify-center text-muted transition-colors hover:bg-primary-soft hover:text-primary" aria-label="Tahun sebelumnya">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </a>
            <span class="border-x border-line px-4 text-sm font-semibold tabular-nums">{{ $year }}</span>
            <a href="{{ route('leave-quota.index', ['year' => $year + 1]) }}" class="flex h-9 w-9 items-center justify-center text-muted transition-colors hover:bg-primary-soft hover:text-primary" aria-label="Tahun berikutnya">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </a>
        </div>
    </x-slot:actions>
</x-page-header>

<form method="POST" action="{{ route('leave-quota.update') }}" x-data="{ q: '' }">
    @csrf
    <input type="hidden" name="year" value="{{ $year }}">

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <section class="card rise rise-1 flex items-center gap-4 p-5">
            <span class="icon-chip bg-primary-soft text-primary"><x-icon name="calendar-days" :size="20" /></span>
            <div class="flex-1">
                <label for="default_quota" class="text-sm text-muted">Jatah default per tahun</label>
                <div class="mt-1 flex items-center gap-2">
                    <input id="default_quota" type="number" name="default_quota" min="0" max="365" value="{{ old('default_quota', $defaultQuota) }}"
                        class="h-9 w-20 rounded-lg border border-line px-2.5 text-base font-semibold tabular-nums">
                    <span class="text-sm text-muted">hari</span>
                </div>
                @error('default_quota') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
            </div>
        </section>
        @foreach ([
            ['Cuti terpakai', $totalUsed.' hari', 'clock', 'bg-status-info-soft text-status-info', 'Total semua karyawan di '.$year],
            ['Kuota habis', $exhausted, 'alert', 'bg-status-bad-soft text-status-bad', 'Karyawan tanpa sisa cuti'],
            ['Jatah khusus', $custom, 'users', 'bg-secondary-soft text-status-warn', 'Berbeda dari jatah default'],
        ] as $i => [$label, $value, $icon, $tone, $note])
            <section class="card rise rise-{{ $i + 2 }} flex items-center gap-4 p-5">
                <span class="icon-chip {{ $tone }}"><x-icon :name="$icon" :size="20" /></span>
                <div>
                    <p class="text-sm text-muted">{{ $label }}</p>
                    <p class="text-2xl font-semibold tabular-nums text-neutral-dark">{{ $value }}</p>
                    <p class="text-xs text-faint">{{ $note }}</p>
                </div>
            </section>
        @endforeach
    </div>

    <div class="card rise rise-3 overflow-hidden">
        <div class="flex flex-wrap items-center gap-2 border-b border-line p-3">
            <label class="relative min-w-56 flex-1">
                <span class="sr-only">Cari</span>
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-faint">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                </span>
                <input type="search" x-model="q" placeholder="Cari nama atau departemen" class="h-9 w-full rounded-lg border border-line pl-9 pr-3 text-sm">
            </label>
            <button type="submit" class="btn btn-primary">Simpan perubahan</button>
        </div>

        <x-table :headers="[['label' => 'Karyawan'], ['label' => 'Pemakaian'], ['label' => 'Sisa'], ['label' => 'Jatah', 'align' => 'right']]">
            @forelse ($rows as $row)
                @php
                    $employee = $row['employee'];
                    $pct = $row['quota'] ? min(100, round($row['used'] / $row['quota'] * 100)) : 100;
                    $leftColor = $row['left'] === 0 ? 'red' : ($row['left'] <= 3 ? 'yellow' : 'green');
                @endphp
                <tr x-show="q === '' || {{ \Illuminate\Support\Js::from(\Illuminate\Support\Str::lower($employee->name.' '.$employee->department?->name)) }}.includes(q.toLowerCase())">
                    <td>
                        <div class="flex items-center gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary">{{ $initials($employee->name) }}</span>
                            <div class="min-w-0">
                                <p class="font-medium text-neutral-dark">{{ $employee->name }}</p>
                                <p class="text-xs text-muted">{{ $employee->department?->name ?? '-' }}</p>
                            </div>
                        </div>
                    </td>
                    <td class="min-w-48">
                        <div class="flex items-center gap-3">
                            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-surface">
                                <div @class(['h-full rounded-full transition-[width] duration-700',
                                    'bg-status-bad' => $leftColor === 'red', 'bg-status-warn' => $leftColor === 'yellow', 'bg-linear-to-r from-primary to-[#3f8f6f]' => $leftColor === 'green'])
                                    style="width: {{ $pct }}%"></div>
                            </div>
                            <span class="w-24 shrink-0 text-xs tabular-nums text-muted">{{ $row['used'] }} dari {{ $row['quota'] }} hari</span>
                        </div>
                    </td>
                    <td><x-badge :color="$leftColor">{{ $row['left'] }} hari</x-badge></td>
                    <td class="text-right">
                        <input type="number" name="quotas[{{ $employee->id }}]" min="0" max="365"
                            value="{{ old('quotas.'.$employee->id, $row['balance'] && $row['balance']->quota !== $defaultQuota ? $row['balance']->quota : null) }}"
                            placeholder="{{ $defaultQuota }}" title="{{ $row['balance'] && $row['balance']->quota !== $defaultQuota ? 'Jatah khusus' : 'Kosong = ikut jatah default' }}"
                            aria-label="Jatah cuti {{ $employee->name }}"
                            class="h-9 w-20 rounded-lg border border-line px-2.5 text-right text-sm font-semibold tabular-nums placeholder:font-normal placeholder:text-faint">
                    </td>
                </tr>
            @empty
                <x-empty-row colspan="4" icon="users">Belum ada karyawan aktif</x-empty-row>
            @endforelse
        </x-table>
        <p class="border-t border-line px-5 py-3 text-xs text-muted">Kolom jatah yang kosong mengikuti jatah default ({{ $defaultQuota }} hari).</p>
    </div>
</form>
@endsection
