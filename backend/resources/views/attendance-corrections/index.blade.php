@extends('layouts.admin')

@section('title', 'Koreksi Absen Manager')

@section('content')
<div class="mb-7">
    <p class="mb-1 text-xs font-semibold uppercase tracking-[0.16em] text-primary/50">Approval management</p>
    <h2 class="text-2xl font-extrabold tracking-tight text-neutral-dark">Koreksi Absen Manager</h2>
    <p class="mt-1 text-sm text-gray-500">Pengajuan jam masuk/pulang yang terlewat dari manager department. Koreksi karyawan diputuskan manager-nya di aplikasi.</p>
</div>

<form method="GET" data-auto-filter class="mb-5 flex flex-wrap items-end gap-3 rounded-xl border border-[#dce7e0] bg-white p-4 shadow-[0_2px_8px_rgba(16,36,27,0.035)]">
    <div>
        <label class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-primary/60">Status</label>
        <select name="status" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
            @foreach (['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'all' => 'Semua'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</form>

<div class="overflow-hidden rounded-xl border border-[#dce7e0] bg-white shadow-[0_2px_8px_rgba(16,36,27,0.035)]">
    <x-table :headers="[['label' => 'Aksi'], ['label' => 'Manager'], ['label' => 'Department'], ['label' => 'Tanggal'], ['label' => 'Jenis'], ['label' => 'Jam'], ['label' => 'Alasan'], ['label' => 'Status']]">
        @forelse ($corrections as $correction)
            <tr>
                <td class="px-4 py-2">
                    @if ($correction->status === 'pending')
                        @can('attendance_corrections.approve')
                            <div class="flex flex-wrap gap-2">
                                <form method="POST" action="{{ route('attendance-corrections.approve', $correction) }}">@csrf<button class="rounded-lg bg-primary px-3 py-1.5 text-sm font-semibold text-white hover:bg-primary/90">Setujui</button></form>
                                <x-modal :title="'Tolak koreksi ' . $correction->employee?->name" trigger="Tolak"><form method="POST" action="{{ route('attendance-corrections.reject', $correction) }}">@csrf<label class="mb-1 block text-sm font-medium">Alasan penolakan</label><textarea name="rejection_reason" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" required></textarea><x-slot:actions><button class="rounded-lg bg-red-600 px-3 py-1.5 text-sm font-semibold text-white">Tolak</button></x-slot:actions></form></x-modal>
                            </div>
                        @endcan
                    @elseif ($correction->status === 'rejected' && $correction->rejection_reason)
                        <span class="text-xs text-gray-500">{{ $correction->rejection_reason }}</span>
                    @endif
                </td>
                <td class="px-4 py-2 font-bold text-neutral-dark">{{ $correction->employee?->name }}</td>
                <td class="px-4 py-2">{{ $correction->employee?->department?->name }}</td>
                <td class="px-4 py-2">{{ $correction->date->translatedFormat('d M Y') }}</td>
                <td class="px-4 py-2"><span class="rounded-md bg-[#edf4ef] px-2 py-1 text-xs font-semibold text-primary">{{ $correction->type === 'check_in' ? 'Absen masuk' : 'Absen pulang' }}</span></td>
                <td class="px-4 py-2 font-semibold">{{ substr($correction->time, 0, 5) }}</td>
                <td class="px-4 py-2 text-gray-500">{{ $correction->reason }}</td>
                <td class="px-4 py-2">
                    <x-badge :color="['pending' => 'yellow', 'approved' => 'green', 'rejected' => 'red'][$correction->status]">{{ $correction->status }}</x-badge>
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">Tidak ada koreksi absen.</td></tr>
        @endforelse
    </x-table>
</div>
@endsection
