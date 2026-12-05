@props(['headers'])

<div class="overflow-x-auto">
<table class="w-full text-sm">
    <thead class="bg-surface/70">
        <tr class="border-b border-line text-left text-xs font-medium text-muted">
            @foreach ($headers as $h)
                <th class="whitespace-nowrap px-4 py-3 {{ ($h['align'] ?? null) === 'right' ? 'text-right' : '' }}">{{ $h['label'] }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody class="divide-y divide-line [&_tr]:transition-colors [&_tr]:duration-200 [&_tr:hover]:bg-primary-soft/40 [&_td]:px-4 [&_td]:py-3">
        {{ $slot }}
    </tbody>
</table>
</div>
