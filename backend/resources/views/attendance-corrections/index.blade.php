@extends('layouts.admin')

@section('title', 'Koreksi Absen Manager')

@section('content')
<div class="mb-7">
    <h2 class="text-xl font-semibold text-neutral-dark">Koreksi Absen Manager</h2>
    <p class="mt-1 text-sm text-muted">Pengajuan jam masuk/pulang yang terlewat dari manager department. Koreksi karyawan diputuskan manager-nya di aplikasi.</p>
</div>

<form method="GET" data-auto-filter class="mb-5 flex flex-wrap items-end gap-3 rounded-lg border border-line bg-white p-4">
    <div>
        <label class="mb-1.5 block text-xs font-medium text-primary/60">Status</label>
        <select name="status" class="rounded-lg border border-line px-3 py-2 text-sm">
            @foreach (['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'all' => 'Semua'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</form>

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Manager'], ['label' => 'Departemen'], ['label' => 'Tanggal'], ['label' => 'Jenis'], ['label' => 'Jam'], ['label' => 'Alasan'], ['label' => 'Status'], ['label' => '', 'align' => 'right']]">
        @forelse ($corrections as $correction)
            <tr>
                <td class="px-4 py-2 font-medium text-neutral-dark">{{ $correction->employee?->name }}</td>
                <td class="px-4 py-2">{{ $correction->employee?->department?->name }}</td>
                <td class="px-4 py-2">{{ $correction->date->translatedFormat('d M Y') }}</td>
                <td class="px-4 py-2"><span class="rounded-md bg-[#edf4ef] px-2 py-1 text-xs font-semibold text-primary">{{ $correction->type === 'check_in' ? 'Absen masuk' : 'Absen pulang' }}</span></td>
                <td class="px-4 py-2 font-semibold">{{ substr($correction->time, 0, 5) }}</td>
                <td class="px-4 py-2 text-muted">{{ $correction->reason }}</td>
                <td class="px-4 py-2">
                    <x-badge :color="['pending' => 'yellow', 'approved' => 'green', 'rejected' => 'red'][$correction->status]">{{ $correction->status }}</x-badge>
                </td>
                <td class="px-4 py-2 text-right">
                    @if ($correction->status === 'pending')
                        @can('attendance_corrections.approve')
                            <div class="flex flex-wrap justify-end gap-1">
                                <form method="POST" action="{{ route('attendance-corrections.approve', $correction) }}">@csrf<button class="btn btn-sm btn-primary">Setujui</button></form>
                                <x-modal :title="'Tolak koreksi ' . $correction->employee?->name" trigger="Tolak"><form method="POST" action="{{ route('attendance-corrections.reject', $correction) }}">@csrf<label class="mb-1 block text-sm font-medium">Alasan penolakan</label><textarea name="rejection_reason" class="w-full rounded-lg border border-line px-3 py-2 text-sm" required></textarea><x-slot:actions><button class="btn btn-danger">Tolak</button></x-slot:actions></form></x-modal>
                            </div>
                        @endcan
                    @elseif ($correction->status === 'rejected' && $correction->rejection_reason)
                        <span class="text-xs text-muted">{{ $correction->rejection_reason }}</span>
                    @endif
                </td>
            </tr>
        @empty
            <x-empty-row colspan="8">Tidak ada koreksi absen</x-empty-row>
        @endforelse
    </x-table>
</div>
@endsection
