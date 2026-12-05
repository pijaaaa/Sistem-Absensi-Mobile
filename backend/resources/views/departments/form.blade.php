@extends('layouts.admin')

@section('title', $department->exists ? 'Ubah Departemen' : 'Tambah Departemen')

@section('content')
<form method="POST"
    action="{{ $department->exists ? route('departments.update', $department) : route('departments.store') }}"
    class="max-w-md rounded-lg border bg-white p-6">
    @csrf
    @if ($department->exists) @method('PUT') @endif

    <x-form-field name="name" label="Nama Department" :value="$department->name" />

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a href="{{ route('departments.index') }}" class="rounded-lg border px-4 py-2 text-sm">Batal</a>
    </div>
</form>
@endsection
