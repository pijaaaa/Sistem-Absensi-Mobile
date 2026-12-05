@extends('layouts.admin')

@section('title', 'Manajemen Akses')

@section('content')
<form method="POST" action="{{ route('access.index') }}" x-data>
    @csrf
    <div class="mb-7 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-neutral-dark">Manajemen Akses</h2>
            <p class="mt-1 text-sm text-muted">Atur izin pengguna berdasarkan modul dan aksi.</p>
        </div>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
    </div>
    <div class="mb-5 rounded-lg border border-line bg-[#f7faf8] p-4 text-sm text-muted">
        Atur izin per modul dan per aksi. Mencentang <strong>Ubah</strong> tidak otomatis mengaktifkan <strong>Hapus</strong>.
        Izin pada modul <em>{{ __('Manajemen Akses') }}</em> dan <em>Manajemen Menu</em> milik superadmin terkunci.
    </div>

    <div class="space-y-4">
        @foreach ($modules as $module)
            <div class="overflow-hidden rounded-lg border border-line bg-white" x-data="{ all: false }">
                <div class="flex items-center justify-between border-b border-[#edf2ee] bg-[#f7faf8] px-5 py-3">
                    <span class="text-sm font-semibold text-neutral-dark">{{ $module->label }} <span class="font-normal text-faint">({{ $module->key }})</span></span>
                    <label class="flex items-center gap-1 text-xs text-muted">
                        <input type="checkbox" x-model="all"
                            @change="$el.closest('.rounded-xl').querySelectorAll('input[type=checkbox]:not([disabled]):not([data-master])').forEach(c => c.checked = all)">
                        Centang semua
                    </label>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-[#edf2ee] bg-white text-left text-xs font-medium text-primary/60">
                                <th class="px-4 py-2">Aksi</th>
                                @foreach ($roles as $roleValue => $role)
                                    <th class="px-4 py-2">{{ $role['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($module->actionList() as $action)
                                @php($key = $module->key.'.'.$action->value)
                                <tr class="border-b border-[#edf2ee] last:border-0 hover:bg-[#f8fbf9]">
                                    <td class="px-4 py-2">{{ $action->label() }} <span class="text-faint">({{ $key }})</span></td>
                                    @foreach ($roles as $roleValue => $role)
                                        @php($checked = $role['granted']->contains($key))
                                        @php($locked = app(\App\Support\Access\PermissionService::class)->isLocked($roleValue, $key))
                                        <td class="px-4 py-2">
                                            <input type="checkbox" name="matrix[{{ $roleValue }}][{{ $key }}]" value="1"
                                                data-master
                                                {{ $checked ? 'checked' : '' }}
                                                {{ $locked ? 'disabled' : '' }}>
                                            @if ($locked)
                                                <input type="hidden" name="matrix[{{ $roleValue }}][{{ $key }}]" value="1">
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary">
            Simpan Perubahan
        </button>
    </div>
</form>
@endsection
