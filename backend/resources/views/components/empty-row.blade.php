@props(['colspan' => 1, 'icon' => 'inbox'])
<tr class="hover:bg-transparent!">
    <td colspan="{{ $colspan }}" class="px-5 py-14">
        <div class="flex flex-col items-center gap-3 text-center">
            <span class="icon-chip h-12 w-12 rounded-full bg-primary-soft text-primary">
                <x-icon :name="$icon" :size="22" />
            </span>
            <p class="text-sm text-muted">{{ $slot }}</p>
        </div>
    </td>
</tr>
