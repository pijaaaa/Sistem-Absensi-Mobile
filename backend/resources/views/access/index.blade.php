@extends('layouts.admin')

@section('title', 'Manajemen Akses')

@section('content')
<form method="POST" action="{{ route('access.index') }}">
    @csrf

    <x-page-header title="Manajemen Akses" subtitle="Izin tiap role per modul dan aksi. Mencentang Ubah tidak otomatis mengaktifkan Hapus.">
        <x-slot:actions>
            <button type="submit" class="btn btn-primary"><x-icon name="check-circle" :size="16" />Simpan perubahan</button>
        </x-slot:actions>
    </x-page-header>

    <div class="rise rise-1 mb-4 flex items-start gap-3 rounded-lg border border-status-info/20 bg-status-info-soft px-4 py-3 text-sm text-status-info">
        <x-icon name="shield" :size="18" class="mt-0.5" />
        <p>Superadmin selalu memiliki semua akses, jadi kolomnya tidak bisa diubah. Centang di kepala kolom untuk memilih semua aksi satu role pada modul itu.</p>
    </div>

    <div class="space-y-4">
        @foreach ($modules as $module)
            <section class="card rise rise-2 overflow-hidden" x-data>
                <div class="flex items-center justify-between gap-3 border-b border-line bg-surface/70 px-5 py-3">
                    <h3 class="text-sm font-semibold text-neutral-dark">{{ $module->label }}</h3>
                    <span class="font-mono text-[11px] text-faint">{{ $module->key }}</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-line text-left text-xs font-medium text-muted">
                                <th class="px-5 py-2.5">Aksi</th>
                                @foreach ($roles as $roleValue => $role)
                                    <th class="w-36 px-4 py-2.5">
                                        @if ($roleValue === 'superadmin')
                                            <span>{{ $role['label'] }}</span>
                                        @else
                                            <label class="flex cursor-pointer items-center gap-2">
                                                <input type="checkbox" title="Semua aksi {{ $role['label'] }}"
                                                    @change="$root.querySelectorAll('[data-role={{ $roleValue }}]').forEach(c => c.checked = $el.checked)">
                                                {{ $role['label'] }}
                                            </label>
                                        @endif
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($module->actionList() as $action)
                                @php($key = $module->key.'.'.$action->value)
                                <tr class="transition-colors hover:bg-primary-soft/30">
                                    <td class="px-5 py-2.5">
                                        <span class="text-neutral-dark">{{ $action->label() }}</span>
                                        <span class="ml-1 font-mono text-[11px] text-faint">{{ $key }}</span>
                                    </td>
                                    @foreach ($roles as $roleValue => $role)
                                        <td class="px-4 py-2.5">
                                            @if ($roleValue === 'superadmin')
                                                <input type="checkbox" checked disabled aria-label="{{ $role['label'] }}: {{ $key }} (selalu)">
                                            @else
                                                <input type="checkbox" name="matrix[{{ $roleValue }}][{{ $key }}]" value="1" data-role="{{ $roleValue }}"
                                                    aria-label="{{ $role['label'] }}: {{ $key }}" @checked($role['granted']->contains($key))>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary">Simpan perubahan</button>
    </div>
</form>
@endsection
