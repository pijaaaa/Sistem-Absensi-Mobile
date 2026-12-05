@extends('layouts.admin')

@section('title', $department->exists ? 'Ubah Departemen' : 'Tambah Departemen')

@section('content')
<x-page-header :title="$department->exists ? $department->name : 'Tambah departemen'" />

<form method="POST"
    action="{{ $department->exists ? route('departments.update', $department) : route('departments.store') }}"
    class="max-w-md rounded-lg border border-line bg-white p-6">
    @csrf
    @if ($department->exists) @method('PUT') @endif

    <x-form-field name="name" label="Nama departemen" :value="$department->name" />

    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">{{ $department->exists ? 'Simpan perubahan' : 'Tambah departemen' }}</button>
        <a href="{{ route('departments.index') }}" class="btn btn-secondary">Batal</a>
    </div>
</form>
@endsection
