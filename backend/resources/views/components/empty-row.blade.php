@props(['colspan' => 1, 'icon' => 'inbox'])
<tr>
    <td colspan="{{ $colspan }}" class="px-5 py-12">
        <div class="flex flex-col items-center gap-2 text-center text-muted">
            <x-icon :name="$icon" :size="24" class="text-faint" />
            <p class="text-sm">{{ $slot }}</p>
        </div>
    </td>
</tr>
