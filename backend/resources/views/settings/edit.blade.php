@extends('layouts.admin')

@section('title', 'Pengaturan')

@section('content')
@php
    $bool = fn ($k) => (bool) old($k, $settings[$k]);
    $start = substr((string) $schedule->start_time, 0, 5);
    $end = substr((string) $schedule->end_time, 0, 5);
    $days = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 0 => 'Min'];
    $zones = ['Asia/Jakarta' => 'WIB (Asia/Jakarta)', 'Asia/Makassar' => 'WITA (Asia/Makassar)', 'Asia/Jayapura' => 'WIT (Asia/Jayapura)'];
    $colors = ['green' => ['Hijau', 'bg-status-ok'], 'yellow' => ['Kuning', 'bg-status-warn'], 'red' => ['Merah', 'bg-status-bad'], 'gray' => ['Abu-abu', 'bg-status-off']];
    // Buka tab yang berisi kesalahan validasi pertama.
    $errorTab = collect($errors->keys())->map(fn ($k) => match (true) {
        str_starts_with($k, 'rules') => 'telat',
        str_starts_with($k, 'notif_') => 'pengingat',
        $k === 'max_backdated_days' => 'pengajuan',
        default => 'jadwal',
    })->first() ?? 'jadwal';
    $tabs = ['jadwal' => ['Jadwal kerja', 'clock'], 'telat' => ['Keterlambatan', 'alert'], 'pengingat' => ['Pengingat', 'inbox'], 'pengajuan' => ['Pengajuan', 'file-text']];
@endphp

<form method="POST" action="{{ route('settings.update') }}" x-data="{ tab: @js($errorTab) }">
    @csrf

    <x-page-header title="Pengaturan" subtitle="Aturan kerja yang berlaku untuk semua karyawan dan aplikasi HP.">
        <x-slot:actions>
            <button type="submit" class="btn btn-primary"><x-icon name="check-circle" :size="16" />Simpan pengaturan</button>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->any())
        <div class="mb-4 flex items-center gap-2.5 rounded-lg border border-status-bad/20 bg-status-bad-soft px-4 py-3 text-sm text-status-bad" role="alert">
            <x-icon name="alert" :size="18" />{{ $errors->first() }}
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-[220px_minmax(0,1fr)]">
        {{-- Navigasi tab --}}
        <nav class="rise rise-1 flex gap-1 overflow-x-auto lg:flex-col" aria-label="Bagian pengaturan">
            @foreach ($tabs as $key => [$label, $icon])
                <button type="button" @click="tab = '{{ $key }}'" :aria-current="tab === '{{ $key }}' && 'page'"
                    :class="tab === '{{ $key }}' ? 'bg-white text-primary shadow-[0_1px_2px_rgba(16,36,27,0.06),0_4px_12px_-4px_rgba(16,36,27,0.12)]' : 'text-muted hover:bg-white/70 hover:text-neutral-dark'"
                    class="flex shrink-0 items-center gap-2.5 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors">
                    <x-icon :name="$icon" :size="18" />{{ $label }}
                </button>
            @endforeach
        </nav>

        <div class="min-w-0">
            {{-- Jadwal kerja --}}
            <section x-show="tab === 'jadwal'" class="card rise p-6">
                <h3 class="text-base font-semibold text-neutral-dark">Jadwal kerja</h3>
                <p class="text-sm text-muted">Dipakai untuk menghitung telat, pulang cepat, alfa, dan jadwal pengingat.</p>

                <p class="mb-2 mt-5 text-sm font-medium">Hari kerja</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($days as $value => $label)
                        <label class="cursor-pointer">
                            <input type="checkbox" name="work_days[]" value="{{ $value }}" class="peer sr-only"
                                @checked(in_array($value, array_map('intval', old('work_days', $schedule->work_days ?? [])), true))>
                            <span class="flex h-10 w-14 items-center justify-center rounded-lg border border-line bg-white text-sm font-medium text-muted transition-colors peer-checked:border-primary peer-checked:bg-primary peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-primary/40">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('work_days') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror

                <div class="mt-5 grid gap-x-4 sm:grid-cols-3">
                    <x-form-field name="start_time" label="Jam masuk" type="time" :value="$start" />
                    <x-form-field name="end_time" label="Jam pulang" type="time" :value="$end" />
                    <div class="mb-5">
                        <label for="timezone" class="mb-1.5 block text-sm font-medium">Zona waktu</label>
                        <select id="timezone" name="timezone" class="h-10 w-full rounded-lg border border-line px-3 text-sm">
                            @foreach ($zones + [$schedule->timezone => $schedule->timezone] as $value => $label)
                                <option value="{{ $value }}" @selected(old('timezone', $schedule->timezone) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('timezone') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            {{-- Aturan keterlambatan --}}
            <section x-show="tab === 'telat'" x-cloak class="card rise p-6">
                <h3 class="text-base font-semibold text-neutral-dark">Aturan keterlambatan</h3>
                <p class="text-sm text-muted">Rentang menit setelah jam masuk ({{ $start }}). Kosongkan "sampai" untuk rentang terakhir. Aturan yang tidak dihitung telat dianggap toleransi.</p>

                <div class="mt-5 space-y-3">
                    @foreach ($latenessRules as $rule)
                        @php($color = old("rules.{$rule->id}.color", $rule->color))
                        <div x-data="{ color: @js($color) }" class="grid items-end gap-3 rounded-lg border border-line p-4 sm:grid-cols-[minmax(0,1fr)_88px_88px_150px_auto]">
                            <div>
                                <label class="mb-1 block text-xs text-muted">Label</label>
                                <div class="flex items-center gap-2">
                                    <span class="h-3 w-3 shrink-0 rounded-full" :class="{{ \Illuminate\Support\Js::from(collect($colors)->map(fn ($c) => $c[1])) }}[color]"></span>
                                    <input name="rules[{{ $rule->id }}][label]" value="{{ old("rules.{$rule->id}.label", $rule->label) }}" class="h-9 w-full rounded-lg border border-line px-3 text-sm">
                                </div>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-muted">Dari (menit)</label>
                                <input type="number" min="0" name="rules[{{ $rule->id }}][from_minute]" value="{{ old("rules.{$rule->id}.from_minute", $rule->from_minute) }}" class="h-9 w-full rounded-lg border border-line px-3 text-sm tabular-nums">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-muted">Sampai</label>
                                <input type="number" min="0" name="rules[{{ $rule->id }}][to_minute]" value="{{ old("rules.{$rule->id}.to_minute", $rule->to_minute) }}" placeholder="∞" class="h-9 w-full rounded-lg border border-line px-3 text-sm tabular-nums">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs text-muted">Warna</label>
                                <select name="rules[{{ $rule->id }}][color]" x-model="color" class="h-9 w-full rounded-lg border border-line px-3 text-sm">
                                    @foreach ($colors as $value => [$label])
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <label class="flex h-9 cursor-pointer items-center gap-2 whitespace-nowrap text-sm">
                                <input type="checkbox" name="rules[{{ $rule->id }}][is_counted_late]" value="1" @checked(old("rules.{$rule->id}.is_counted_late", $rule->is_counted_late))>
                                Dihitung telat
                            </label>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Pengingat --}}
            <section x-show="tab === 'pengingat'" x-cloak class="space-y-4" x-data="{ on: @js($bool('notif_reminder_enabled')) }">
                <div class="card rise p-6">
                    <h3 class="text-base font-semibold text-neutral-dark">Pengingat absen (push ke HP)</h3>
                    <p class="text-sm text-muted">Dikirim server ke karyawan yang belum absen. Tidak dikirim di hari libur atau saat cuti.</p>
                    <div class="mt-3 divide-y divide-line">
                        <x-switch name="notif_reminder_enabled" :checked="$bool('notif_reminder_enabled')" x-model="on"
                            label="Aktifkan pengingat" description="Matikan untuk menghentikan semua pengingat absen di bawah ini" />
                        <div :class="! on && 'pointer-events-none opacity-50'" class="divide-y divide-line transition-opacity">
                            <div class="grid items-center gap-4 sm:grid-cols-[minmax(0,1fr)_160px]">
                                <x-switch name="notif_reminder_checkin_enabled" :checked="$bool('notif_reminder_checkin_enabled')" label="Pengingat absen masuk" description="Sekian menit sebelum jam masuk" />
                                <x-form-field name="notif_reminder_checkin_offset" label="Menit sebelum" type="number" :value="$settings['notif_reminder_checkin_offset']" />
                            </div>
                            <div class="grid items-center gap-4 sm:grid-cols-[minmax(0,1fr)_160px]">
                                <x-switch name="notif_reminder_checkout_enabled" :checked="$bool('notif_reminder_checkout_enabled')" label="Pengingat absen pulang" description="Sekian menit sebelum jam pulang" />
                                <x-form-field name="notif_reminder_checkout_offset" label="Menit sebelum" type="number" :value="$settings['notif_reminder_checkout_offset']" />
                            </div>
                            <div class="grid items-center gap-4 sm:grid-cols-[minmax(0,1fr)_160px]">
                                <x-switch name="notif_reminder_forgot_checkout_enabled" :checked="$bool('notif_reminder_forgot_checkout_enabled')" label="Pengingat lupa pulang" description="Bila belum absen pulang sekian menit setelah jam pulang" />
                                <x-form-field name="notif_reminder_forgot_checkout_after" label="Menit setelah" type="number" :value="$settings['notif_reminder_forgot_checkout_after']" />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card rise rise-1 p-6" x-data="{ time: @js(sprintf('%02d:%02d', old('notif_summary_hour', $settings['notif_summary_hour']), old('notif_summary_minute', $settings['notif_summary_minute']))) }">
                    <h3 class="text-base font-semibold text-neutral-dark">Ringkasan harian untuk manager</h3>
                    <div class="mt-3 grid items-center gap-4 sm:grid-cols-[minmax(0,1fr)_160px]">
                        <x-switch name="notif_summary_enabled" :checked="$bool('notif_summary_enabled')" label="Kirim ringkasan kehadiran tim" description="Jumlah hadir, telat, dan belum absen di departemennya, setiap hari kerja" />
                        <div class="mb-5">
                            <label for="summary_time" class="mb-1.5 block text-sm font-medium">Jam kirim</label>
                            <input id="summary_time" type="time" x-model="time" class="h-10 w-full rounded-lg border border-line px-3 text-sm">
                            <input type="hidden" name="notif_summary_hour" :value="parseInt(time.split(':')[0] || 0)">
                            <input type="hidden" name="notif_summary_minute" :value="parseInt(time.split(':')[1] || 0)">
                        </div>
                    </div>
                </div>
            </section>

            {{-- Pengajuan & data --}}
            <section x-show="tab === 'pengajuan'" x-cloak class="card rise p-6">
                <h3 class="text-base font-semibold text-neutral-dark">Pengajuan & data</h3>
                <div class="mt-5 grid gap-x-6 sm:grid-cols-2">
                    <div>
                        <x-form-field name="max_backdated_days" label="Batas pengajuan mundur (hari)" type="number" :value="$settings['max_backdated_days']" />
                        <p class="-mt-3 text-xs text-muted">Izin dan sakit boleh diajukan untuk tanggal yang sudah lewat sampai sekian hari. Cuti tidak bisa mundur.</p>
                    </div>
                    <div>
                        <x-form-field name="notif_retention_days" label="Simpan notifikasi (hari)" type="number" :value="$settings['notif_retention_days']" />
                        <p class="-mt-3 text-xs text-muted">Notifikasi yang lebih lama dari ini dihapus otomatis.</p>
                    </div>
                </div>
            </section>
        </div>
    </div>
</form>
@endsection
