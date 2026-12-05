@extends('layouts.admin')

@section('title', 'Approval Kehadiran')

@section('content')
<div class="mb-7">
    <h2 class="text-xl font-semibold text-neutral-dark">Approval Kehadiran</h2>
    <p class="mt-1 text-sm text-muted">Tinjau absensi dari perangkat cadangan yang menunggu persetujuan.</p>
</div>

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Karyawan'], ['label' => 'Departemen'], ['label' => 'Tanggal'], ['label' => 'Jam Masuk'], ['label' => 'Perangkat'], ['label' => '', 'align' => 'right']]">
        @forelse ($attendances as $attendance)
            <tr>
                <td class="px-4 py-2 font-medium text-neutral-dark">{{ $attendance->employee?->name }}</td>
                <td class="px-4 py-2">{{ $attendance->employee?->department?->name }}</td>
                <td class="px-4 py-2">{{ $attendance->date->format('d M Y') }}</td>
                <td class="px-4 py-2">{{ $attendance->check_in_at?->format('H:i') ?? '-' }}</td>
                <td class="px-4 py-2"><x-badge color="yellow">Perangkat cadangan</x-badge></td>
                <td class="px-4 py-2 text-right">
                    @can('attendance_approval.approve')
                        <div class="flex gap-1">
                            <form method="POST" action="{{ route('attendance-approval.approve', $attendance) }}">@csrf<button class="btn btn-sm btn-primary">Setujui</button></form>
                            <form method="POST" action="{{ route('attendance-approval.reject', $attendance) }}">@csrf<button class="rounded-lg bg-[#fde8e7] px-2.5 py-1.5 text-xs font-semibold text-[#b42318] hover:bg-red-100">Tolak</button></form>
                        </div>
                    @endcan
                </td>
            </tr>
        @empty
            <x-empty-row colspan="6">Tidak ada approval kehadiran yang menunggu</x-empty-row>
        @endforelse
    </x-table>
</div>

<div class="mt-4">{{ $attendances->links() }}</div>
@endsection
