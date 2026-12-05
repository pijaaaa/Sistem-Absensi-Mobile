@extends('layouts.app')

@section('title', 'Masuk')

@section('body')
<div class="flex min-h-full bg-surface">
    {{-- Panel identitas: jam WIB berjalan sebagai sorotan, motif lingkaran seperti muka jam --}}
    <aside class="relative hidden w-[46%] max-w-2xl flex-col justify-between overflow-hidden bg-linear-to-br from-[#235846] via-primary to-[#0f2e24] p-12 text-white lg:flex">
        <div class="pointer-events-none absolute -right-40 top-1/2 h-[560px] w-[560px] -translate-y-1/2 rounded-full border border-white/10"></div>
        <div class="pointer-events-none absolute -right-24 top-1/2 h-[400px] w-[400px] -translate-y-1/2 rounded-full border border-white/10"></div>
        <div class="pointer-events-none absolute -right-8 top-1/2 h-[240px] w-[240px] -translate-y-1/2 rounded-full border-[18px] border-white/5"></div>

        <div class="relative flex items-center gap-3">
            <img src="{{ asset('images/logo.png') }}" alt="" class="h-12 w-12 rounded-full shadow-[0_6px_16px_-4px_rgba(0,0,0,0.45)]">
            <div class="leading-tight">
                <p class="text-base font-semibold">Sistem Absensi Karyawan</p>
                <p class="text-sm text-secondary/90">Panel HR & superadmin</p>
            </div>
        </div>

        <div class="relative" x-data="{
                now: new Date(),
                init() { setInterval(() => this.now = new Date(), 1000) },
                fmt(opts) { return new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', ...opts }).format(this.now) },
            }">
            <p class="text-sm font-medium text-white/60">Waktu kantor sekarang</p>
            <p class="mt-2 flex items-baseline gap-3">
                <span class="text-7xl font-semibold tabular-nums tracking-tight" x-text="fmt({ hour: '2-digit', minute: '2-digit', hour12: false }).replace('.', ':')">--:--</span>
                <span class="text-2xl font-medium tabular-nums text-secondary" x-text="fmt({ second: '2-digit' }).padStart(2, '0')">--</span>
                <span class="text-lg text-white/60">WIB</span>
            </p>
            <p class="mt-1 text-lg text-white/80" x-text="fmt({ weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })"></p>
        </div>

        <ul class="relative grid gap-3 text-sm">
            @foreach ([['scan-face', 'Absen dengan verifikasi wajah'], ['map-pin', 'Dibatasi area lokasi kantor'], ['check-circle', 'Persetujuan, monitoring & laporan dalam satu panel']] as [$icon, $text])
                <li class="flex items-center gap-3 text-white/85">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/10 text-secondary"><x-icon :name="$icon" :size="18" /></span>
                    {{ $text }}
                </li>
            @endforeach
        </ul>
    </aside>

    {{-- Form masuk --}}
    <main class="flex flex-1 flex-col items-center justify-center px-5 py-10">
        <div class="rise w-full max-w-sm">
            <div class="mb-8 text-center lg:hidden">
                <img src="{{ asset('images/logo.png') }}" alt="" class="mx-auto h-20 w-20">
                <p class="mt-3 text-base font-semibold text-neutral-dark">Sistem Absensi Karyawan</p>
            </div>

            @auth
                {{-- Sudah masuk: ganti akun harus keluar dulu, jadi tawarkan langsung di sini. --}}
                <h1 class="text-2xl font-semibold tracking-tight text-neutral-dark">Anda sedang masuk sebagai</h1>
                <div class="card mt-6 p-5">
                    <div class="flex items-center gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-full bg-primary text-sm font-semibold text-white">
                            {{ \Illuminate\Support\Str::of(auth()->user()->name)->explode(' ')->take(2)->map(fn ($w) => \Illuminate\Support\Str::substr($w, 0, 1))->implode('') }}
                        </span>
                        <div>
                            <p class="font-semibold text-neutral-dark">{{ auth()->user()->name }}</p>
                            <p class="text-sm text-muted">{{ auth()->user()->role->label() }} · {{ auth()->user()->email }}</p>
                        </div>
                    </div>
                    <div class="mt-5 grid gap-2">
                        <a href="{{ route('dashboard') }}" class="btn btn-primary h-10 w-full">Lanjut ke Dashboard<x-icon name="arrow-right" :size="16" /></a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="btn btn-secondary h-10 w-full">Keluar & ganti akun</button>
                        </form>
                    </div>
                </div>
            @else
                <h1 class="text-2xl font-semibold tracking-tight text-neutral-dark">Masuk</h1>
                <p class="mt-1 text-sm text-muted">Gunakan akun HR atau superadmin. Karyawan dan manager memakai aplikasi HP.</p>

                @if ($errors->any())
                    <div class="mt-5 flex items-start gap-2.5 rounded-lg border border-status-bad/20 bg-status-bad-soft px-4 py-3 text-sm text-status-bad" role="alert">
                        <x-icon name="alert" :size="18" class="mt-0.5" />{{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4"
                    x-data="{ show: false, busy: false }" @submit="busy = true">
                    @csrf
                    <div>
                        <label for="email" class="mb-1.5 block text-sm font-medium text-neutral-dark">Email</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-faint"><x-icon name="mail" :size="18" /></span>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                                class="h-11 w-full rounded-lg border bg-white pl-10 pr-3 text-sm {{ $errors->has('email') ? 'border-status-bad' : 'border-line' }}">
                        </div>
                    </div>
                    <div>
                        <label for="password" class="mb-1.5 block text-sm font-medium text-neutral-dark">Password</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-faint"><x-icon name="lock" :size="18" /></span>
                            <input id="password" name="password" :type="show ? 'text' : 'password'" type="password" required autocomplete="current-password"
                                class="h-11 w-full rounded-lg border border-line bg-white pl-10 pr-11 text-sm">
                            <button type="button" @click="show = !show" :aria-label="show ? 'Sembunyikan password' : 'Tampilkan password'"
                                class="absolute inset-y-0 right-1 my-1 flex w-9 items-center justify-center rounded-md text-faint transition-colors hover:bg-surface hover:text-neutral-dark">
                                <span x-show="!show"><x-icon name="eye" :size="18" /></span>
                                <span x-show="show" x-cloak><x-icon name="eye-off" :size="18" /></span>
                            </button>
                        </div>
                    </div>
                    <label class="flex w-fit items-center gap-2 text-sm text-muted">
                        <input type="checkbox" name="remember" value="1" class="rounded border-line">
                        Ingat saya di perangkat ini
                    </label>
                    <button type="submit" :disabled="busy" class="btn btn-primary h-11 w-full text-sm disabled:cursor-wait disabled:opacity-80">
                        <svg x-show="busy" x-cloak class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" class="opacity-25"/>
                            <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
                        </svg>
                        <span x-text="busy ? 'Memproses…' : 'Masuk'">Masuk</span>
                    </button>
                </form>
                <p class="mt-6 text-center text-xs text-faint">Lupa password? Hubungi superadmin untuk reset password.</p>
            @endauth
        </div>
        <p class="mt-10 text-xs text-faint">© {{ now()->year }} Sistem Absensi Karyawan</p>
    </main>
</div>
@endsection
