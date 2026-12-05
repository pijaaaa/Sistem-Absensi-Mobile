@extends('layouts.admin')

@section('title', 'Profil Akun')

@section('content')
@php
    $initials = \Illuminate\Support\Str::of($user->name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('');
    $pwErrors = $errors->getBag('password');
@endphp

<x-page-header title="Profil akun" subtitle="Nama tampilan dan keamanan akun Anda." />

<div class="grid gap-4 lg:grid-cols-[340px_minmax(0,1fr)]">
    {{-- Kartu identitas --}}
    <section class="rise relative self-start overflow-hidden rounded-xl bg-linear-to-br from-[#235846] via-primary to-[#143a2e] p-6 text-white shadow-[0_12px_32px_-12px_rgba(28,77,61,0.6)]">
        <div class="pointer-events-none absolute -right-12 -top-12 h-40 w-40 rounded-full border-[22px] border-white/5"></div>
        <span class="relative flex h-16 w-16 items-center justify-center rounded-full bg-secondary text-xl font-semibold text-neutral-dark shadow-[0_4px_12px_-2px_rgba(245,158,11,0.5)]">{{ $initials }}</span>
        <h3 class="relative mt-4 text-lg font-semibold">{{ $user->name }}</h3>
        <p class="relative text-sm text-white/70">{{ $user->email }}</p>
        <span class="relative mt-3 inline-flex rounded-full bg-white/15 px-3 py-1 text-xs font-medium">{{ $user->role->label() }}</span>

        @if ($user->employee)
            <dl class="relative mt-6 space-y-3 border-t border-white/10 pt-5 text-sm">
                @foreach ([['NIP', $user->employee->nip], ['Departemen', $user->employee->department?->name], ['Lokasi absen', $user->employee->workLocation?->name]] as [$label, $value])
                    <div class="flex justify-between gap-4">
                        <dt class="text-white/60">{{ $label }}</dt>
                        <dd class="text-right font-medium">{{ $value ?? '-' }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </section>

    <div class="space-y-4">
        <form method="POST" action="{{ route('profile.update') }}" class="card rise rise-1 p-6">
            @csrf @method('PUT')
            <input type="hidden" name="section" value="profile">
            <h3 class="text-base font-semibold text-neutral-dark">Info akun</h3>
            <p class="mb-5 text-sm text-muted">Nama ini tampil di sidebar dan di log aktivitas.</p>
            <div class="grid gap-x-4 sm:grid-cols-2">
                <x-form-field name="name" label="Nama" :value="$user->name" />
                <x-form-field name="email_display" label="Email" :value="$user->email" readonly />
            </div>
            <p class="-mt-3 mb-5 text-xs text-muted">Email dipakai untuk login dan hanya bisa diubah superadmin lewat halaman Karyawan.</p>
            <button class="btn btn-primary">Simpan nama</button>
        </form>

        <form method="POST" action="{{ route('profile.update') }}" class="card rise rise-2 p-6" x-data="{ show: false }">
            @csrf @method('PUT')
            <input type="hidden" name="section" value="password">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold text-neutral-dark">Ganti password</h3>
                    <p class="mb-5 text-sm text-muted">Minimal 8 karakter. Setelah diganti, login di aplikasi HP perlu diulang.</p>
                </div>
                <label class="flex cursor-pointer items-center gap-2 text-xs text-muted">
                    <input type="checkbox" x-model="show"> Tampilkan
                </label>
            </div>

            @foreach ([['current_password', 'Password saat ini', 'current-password'], ['password', 'Password baru', 'new-password'], ['password_confirmation', 'Ulangi password baru', 'new-password']] as [$field, $label, $auto])
                <div class="mb-4 max-w-md">
                    <label for="{{ $field }}" class="mb-1.5 block text-sm font-medium">{{ $label }}</label>
                    <input id="{{ $field }}" name="{{ $field }}" :type="show ? 'text' : 'password'" type="password" autocomplete="{{ $auto }}"
                        class="h-10 w-full rounded-lg border px-3 text-sm {{ $pwErrors->has($field) ? 'border-status-bad' : 'border-line' }}">
                    @if ($pwErrors->has($field))
                        <p class="mt-1 text-xs text-status-bad">{{ $pwErrors->first($field) }}</p>
                    @endif
                </div>
            @endforeach
            <button class="btn btn-primary"><x-icon name="shield" :size="16" />Ganti password</button>
        </form>
    </div>
</div>
@endsection
