@extends('layouts.admin')

@section('title', 'Perangkat')

@section('content')
<div class="mb-7">
    <h2 class="text-xl font-semibold text-neutral-dark">Perangkat Terdaftar</h2>
    <p class="mt-1 text-sm text-muted">Kelola perangkat yang terhubung dengan akun karyawan.</p>
</div>

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Karyawan'], ['label' => 'Departemen'], ['label' => 'Perangkat'], ['label' => 'UID'], ['label' => 'Tipe'], ['label' => 'Status'], ['label' => 'Terdaftar'], ['label' => '', 'align' => 'right']]">
        @forelse ($devices as $device)
            <tr>
                <td class="px-4 py-2 font-medium text-neutral-dark">{{ $device->employee?->name }}</td>
                <td class="px-4 py-2">{{ $device->employee?->department?->name }}</td>
                <td class="px-4 py-2 font-semibold text-primary">{{ $device->name }}</td>
                <td class="px-4 py-2 text-muted">{{ $device->device_uid }}</td>
                <td class="px-4 py-2">
                    <x-badge :color="$device->type === 'primary' ? 'blue' : 'gray'">{{ $device->type }}</x-badge>
                </td>
                <td class="px-4 py-2">
                    <x-badge :color="$device->status === 'active' ? 'green' : 'red'">{{ $device->status }}</x-badge>
                </td>
                <td class="px-4 py-2">{{ $device->registered_at?->timezone(config('app.schedule_timezone'))->format('d M Y') }}</td>
                <td class="px-4 py-2 text-right">
                    @can('devices.update')
                        <x-modal :title="'Reset device ' . $device->employee?->name" trigger="Reset"><p class="text-sm text-muted">Hapus binding device ini? Karyawan bisa mendaftarkan device baru saat login berikutnya.</p><x-slot:actions><form method="POST" action="{{ route('devices.destroy', $device) }}">@csrf @method('DELETE')<button class="rounded-lg bg-[#fde8e7] px-3 py-1.5 text-sm font-semibold text-[#b42318] hover:bg-red-100">Reset</button></form></x-slot:actions></x-modal>
                    @endcan
                </td>
            </tr>
        @empty
            <x-empty-row colspan="8">Belum ada perangkat terdaftar</x-empty-row>
        @endforelse
    </x-table>
</div>

<div class="mt-4 flex flex-col gap-2 text-xs text-muted sm:flex-row sm:items-center sm:justify-between">
    <span>Perangkat terdaftar: {{ $devices->total() }}</span>
    <div>{{ $devices->links() }}</div>
</div>
@endsection
