@extends('layouts.admin')

@section('title', 'Profil Akun')

@section('content')
<div class="max-w-xl rounded-lg border border-line bg-white p-6">
    <h2 class="text-lg font-medium text-neutral-dark">Profil Akun</h2>
    <p class="mt-1 text-sm text-muted">Ubah nama dan password akun {{ auth()->user()->role->label() }}.</p>

    <form method="POST" action="{{ route('profile.update') }}" class="mt-6 space-y-4">
        @csrf
        @method('PUT')
        <div>
            <label class="mb-1.5 block text-sm font-semibold text-primary">Nama</label>
            <input name="name" value="{{ old('name', auth()->user()->name) }}" required class="w-full rounded-lg border border-line px-3 py-2 text-sm">
            @error('name') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="mb-1.5 block text-sm font-semibold text-primary">Password baru</label>
            <input type="password" name="password" class="w-full rounded-lg border border-line px-3 py-2 text-sm">
            <p class="mt-1 text-xs text-muted">Kosongkan jika tidak ingin mengganti password. Minimal 8 karakter.</p>
            @error('password') <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="mb-1.5 block text-sm font-semibold text-primary">Konfirmasi password</label>
            <input type="password" name="password_confirmation" class="w-full rounded-lg border border-line px-3 py-2 text-sm">
        </div>
        <button class="btn btn-primary">Simpan Perubahan</button>
    </form>
</div>
@endsection
