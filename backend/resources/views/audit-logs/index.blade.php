@extends('layouts.admin')

@section('title', 'Audit Log')

@section('content')
<div class="mb-7">
    <h2 class="text-xl font-semibold text-neutral-dark">Audit Log</h2>
    <p class="mt-1 text-sm text-muted">Pantau seluruh aktivitas perubahan di dalam sistem.</p>
</div>

<form method="GET" data-auto-filter class="mb-5 flex flex-wrap items-end gap-3 rounded-lg border border-line bg-white p-4">
    <div>
        <label class="mb-1.5 block text-xs font-medium text-primary/60">Aktor</label>
        <select name="actor_id" class="rounded-lg border border-line px-3 py-2 text-sm">
            <option value="">Semua</option>
            @foreach ($actors as $actor)
                <option value="{{ $actor->id }}" @selected(request('actor_id') == $actor->id)>{{ $actor->name }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="mb-1.5 block text-xs font-medium text-primary/60">Aksi</label>
        <input type="text" name="action" value="{{ request('action') }}" class="rounded-lg border border-line px-3 py-2 text-sm">
    </div>
    <div>
        <label class="mb-1.5 block text-xs font-medium text-primary/60">Dari</label>
        <input type="date" name="from" value="{{ request('from') }}" class="rounded-lg border border-line px-3 py-2 text-sm">
    </div>
    <div>
        <label class="mb-1.5 block text-xs font-medium text-primary/60">Sampai</label>
        <input type="date" name="to" value="{{ request('to') }}" class="rounded-lg border border-line px-3 py-2 text-sm">
    </div>
</form>

<div class="overflow-hidden rounded-lg border border-line bg-white">
    <x-table :headers="[['label' => 'Waktu'], ['label' => 'Aktor'], ['label' => 'Aksi'], ['label' => 'Entitas']]">
        @forelse ($logs as $log)
            <tr>
                <td class="px-4 py-2">{{ $log->created_at->timezone(config('app.schedule_timezone'))->format('d M Y H:i') }}</td>
                <td class="px-4 py-2 font-semibold text-neutral-dark">{{ $log->actor?->name ?? 'Sistem' }}</td>
                <td class="px-4 py-2"><x-badge color="blue">{{ $log->action }}</x-badge></td>
                <td class="px-4 py-2 text-muted">{{ class_basename($log->entity_type ?? '') }} #{{ $log->entity_id }}</td>
            </tr>
        @empty
            <x-empty-row colspan="4">Belum ada log</x-empty-row>
        @endforelse
    </x-table>
</div>

<div class="mt-4">{{ $logs->links() }}</div>
@endsection
