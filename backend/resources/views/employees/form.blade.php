@extends('layouts.admin')

@section('title', $employee->exists ? 'Ubah Karyawan' : 'Tambah Karyawan')

@section('content')
@php($role = old('role', $employee->user?->role?->value ?? 'karyawan'))
<x-page-header :title="$employee->exists ? $employee->name : 'Tambah karyawan'"
    :subtitle="$employee->exists ? 'Ubah data karyawan dan akun loginnya.' : 'Akun login dibuat bersamaan; karyawan wajib mengganti password saat login pertama.'" />

<form method="POST"
    action="{{ $employee->exists ? route('employees.update', $employee) : route('employees.store') }}"
    class="max-w-3xl divide-y divide-line rounded-lg border border-line bg-white">
    @csrf
    @if ($employee->exists) @method('PUT') @endif

    <section class="grid gap-x-4 p-6 sm:grid-cols-2">
        <h3 class="mb-4 text-sm font-semibold text-neutral-dark sm:col-span-2">Data karyawan</h3>
        <x-form-field name="name" label="Nama lengkap" :value="$employee->name" />
        <x-form-field name="nip" label="NIP" :value="$employee->nip" />
        <div class="mb-5">
            <label for="department_id" class="mb-1.5 block text-sm font-medium">Departemen</label>
            <select id="department_id" name="department_id" class="h-10 w-full rounded-lg border border-line px-3 text-sm">
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected(old('department_id', $employee->department_id) == $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
            @error('department_id') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
        </div>
        <div class="mb-5">
            <label for="work_location_id" class="mb-1.5 block text-sm font-medium">Lokasi absen</label>
            <select id="work_location_id" name="work_location_id" class="h-10 w-full rounded-lg border border-line px-3 text-sm">
                @foreach ($locations as $location)
                    <option value="{{ $location->id }}" @selected(old('work_location_id', $employee->work_location_id) == $location->id)>{{ $location->name }}</option>
                @endforeach
            </select>
            @error('work_location_id') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
        </div>
    </section>

    <section class="grid gap-x-4 p-6 sm:grid-cols-2">
        <h3 class="mb-4 text-sm font-semibold text-neutral-dark sm:col-span-2">Akun login</h3>
        <x-form-field name="email" label="Email" type="email" :value="$employee->user?->email" />
        <div class="mb-5">
            <label for="role" class="mb-1.5 block text-sm font-medium">Role</label>
            <select id="role" name="role" class="h-10 w-full rounded-lg border border-line px-3 text-sm">
                <option value="karyawan" @selected($role === 'karyawan')>Karyawan</option>
                <option value="manager_department" @selected($role === 'manager_department')>Manager Department</option>
                <option value="hr" @selected($role === 'hr')>HR</option>
            </select>
            @error('role') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
        </div>
        <x-form-field name="password" :label="$employee->exists ? 'Password baru' : 'Password awal'" type="password" />
        <x-form-field name="password_confirmation" label="Ulangi password" type="password" />
        <div class="-mt-2 flex flex-wrap items-center gap-3 sm:col-span-2">
            <button type="button" id="generate-password" class="btn btn-sm btn-secondary">Buat password acak</button>
            <p id="password-hint" class="text-xs text-muted">
                @if ($employee->exists)
                    Kosongkan bila password tidak diubah. Bila diisi, karyawan wajib menggantinya saat login dan semua sesi lamanya keluar.
                @else
                    Berikan password ini ke karyawan; ia wajib menggantinya saat login pertama.
                @endif
            </p>
        </div>
    </section>

    <section class="p-6">
        <h3 class="mb-3 text-sm font-semibold text-neutral-dark">Status</h3>
        <label class="flex items-start gap-3 text-sm">
            <input type="checkbox" name="is_active" value="1" class="mt-0.5" @checked(old('is_active', $employee->is_active ?? true))>
            <span>
                <span class="font-medium">Aktif</span>
                <span class="block text-muted">Karyawan nonaktif tidak bisa login, tidak ditandai alfa, dan tidak muncul di laporan. Riwayat absensinya tetap tersimpan.</span>
            </span>
        </label>
    </section>

    <div class="flex gap-2 p-6">
        <button type="submit" class="btn btn-primary">{{ $employee->exists ? 'Simpan perubahan' : 'Tambah karyawan' }}</button>
        <a href="{{ route('employees.index') }}" class="btn btn-secondary">Batal</a>
    </div>
</form>

<script>
    // Password sementara: 10 karakter tanpa huruf/angka yang mirip (0/O, 1/l/I).
    document.getElementById('generate-password').addEventListener('click', () => {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        const bytes = crypto.getRandomValues(new Uint32Array(10));
        const value = Array.from(bytes, b => chars[b % chars.length]).join('');
        for (const id of ['password', 'password_confirmation']) {
            const input = document.getElementById(id);
            input.value = value;
            input.type = 'text';
        }
    });
</script>
@endsection
