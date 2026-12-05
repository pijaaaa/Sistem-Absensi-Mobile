@props(['title' => 'Konfirmasi', 'trigger' => 'Buka', 'triggerIcon' => null, 'iconOnly' => false])

<div x-data="{ open: false }" class="inline">
    <button type="button" @click="open = true" class="btn btn-sm btn-ghost-danger {{ $iconOnly ? 'w-8 px-0' : '' }}" @if ($iconOnly) title="{{ $trigger }}" @endif>
        @if ($triggerIcon) <x-icon :name="$triggerIcon" :size="16" /> @endif
        <span @class(['sr-only' => $iconOnly])>{{ $trigger }}</span>
    </button>

    <template x-if="open">
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-neutral-dark/40 p-4" @keydown.escape.window="open = false">
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-lg" @click.away="open = false" role="dialog" aria-modal="true">
                <h3 class="mb-2 text-base font-semibold">{{ $title }}</h3>
                <div class="text-sm text-muted">{{ $slot }}</div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" @click="open = false" class="btn btn-secondary">Batal</button>
                    {{ $actions ?? '' }}
                </div>
            </div>
        </div>
    </template>
</div>
