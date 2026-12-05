@extends('layouts.admin')

@section('title', 'Pengajuan Manager')

@section('content')
<div class="mb-7">
    <h2 class="text-xl font-semibold text-neutral-dark">Pengajuan Manager</h2>
    <p class="mt-1 text-sm text-muted">Tinjau dan kelola pengajuan dari setiap departemen.</p>
</div>

<form method="GET" data-auto-filter class="mb-5 flex flex-wrap items-end gap-3 rounded-lg border border-line bg-white p-4">
    <div>
        <label class="mb-1.5 block text-xs font-medium text-primary/60">Status Pengajuan</label>
        <select name="status" class="rounded-lg border border-line px-3 py-2 text-sm">
            @foreach (['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'all' => 'Semua'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</form>

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Manager'], ['label' => 'Departemen'], ['label' => 'Jenis'], ['label' => 'Tanggal'], ['label' => 'Alasan'], ['label' => 'Status'], ['label' => '', 'align' => 'right']]">
        @forelse ($requests as $request)
            <tr>
                <td class="px-4 py-2 font-medium text-neutral-dark">{{ $request->employee?->name }}</td>
                <td class="px-4 py-2">{{ $request->employee?->department?->name }}</td>
                <td class="px-4 py-2"><span class="rounded-md bg-[#edf4ef] px-2 py-1 text-xs font-semibold text-primary">{{ $request->type }}</span></td>
                <td class="px-4 py-2">{{ $request->start_date->format('d M') }} – {{ $request->end_date->format('d M Y') }}</td>
                <td class="px-4 py-2 text-muted">{{ $request->reason }}</td>
                <td class="px-4 py-2">
                    <x-badge :color="['pending' => 'yellow', 'approved' => 'green', 'rejected' => 'red'][$request->status]">{{ $request->status }}</x-badge>
                </td>
                <td class="px-4 py-2 text-right">
                    @if ($request->status === 'pending')
                        @can('leave_requests.approve')
                            <div class="flex flex-wrap justify-end gap-1">
                                <form method="POST" action="{{ route('leave-requests.approve', $request) }}">@csrf<button class="btn btn-sm btn-primary">Setujui</button></form>
                                <x-modal :title="'Tolak pengajuan ' . $request->employee?->name" trigger="Tolak"><form method="POST" action="{{ route('leave-requests.reject', $request) }}">@csrf<label class="mb-1 block text-sm font-medium">Alasan penolakan</label><textarea name="rejection_reason" class="w-full rounded-lg border border-line px-3 py-2 text-sm" required></textarea><x-slot:actions><button class="btn btn-danger">Tolak</button></x-slot:actions></form></x-modal>
                            </div>
                        @endcan
                    @endif
                </td>
            </tr>
        @empty
            <x-empty-row colspan="7">Tidak ada pengajuan</x-empty-row>
        @endforelse
    </x-table>
</div>
@endsection
