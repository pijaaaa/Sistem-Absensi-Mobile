@props(['headers'])

<div class="overflow-x-auto">
<table class="w-full text-sm">
    <thead>
        <tr class="border-b border-line text-left text-xs font-medium text-muted">
            @foreach ($headers as $h)
                <th class="whitespace-nowrap px-5 py-3 {{ ($h['align'] ?? null) === 'right' ? 'text-right' : '' }}">{{ $h['label'] }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody class="divide-y divide-line [&_tr:hover]:bg-surface/60 [&_td]:px-5 [&_td]:py-3">
        {{ $slot }}
    </tbody>
</table>
</div>
