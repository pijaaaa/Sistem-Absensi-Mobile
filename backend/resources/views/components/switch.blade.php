@props(['name', 'checked' => false, 'label', 'description' => null])
{{-- Sakelar on/off; mengirim name=1 bila aktif (controller membaca $request->boolean()). --}}
<label class="flex cursor-pointer items-start justify-between gap-4 py-3">
    <span>
        <span class="block text-sm font-medium text-neutral-dark">{{ $label }}</span>
        @if ($description)
            <span class="block text-xs text-muted">{{ $description }}</span>
        @endif
    </span>
    <span class="relative mt-0.5 inline-flex shrink-0 items-center">
        <input type="checkbox" name="{{ $name }}" value="1" @checked($checked) {{ $attributes->merge(['class' => 'peer sr-only']) }}>
        <span class="h-6 w-11 rounded-full bg-line transition-colors peer-checked:bg-primary peer-focus-visible:ring-2 peer-focus-visible:ring-primary/40"></span>
        <span class="absolute left-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5"></span>
    </span>
</label>
