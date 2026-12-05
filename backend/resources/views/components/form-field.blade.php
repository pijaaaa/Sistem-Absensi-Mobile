@props(['label' => null, 'name', 'type' => 'text', 'value' => null, 'readonly' => false])

<div class="mb-5">
    @if ($label)
        <label for="{{ $name }}" class="mb-1.5 block text-sm font-medium text-neutral-dark">{{ $label }}</label>
    @endif
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $value) }}"
        autocomplete="off" {{ $readonly ? 'readonly' : '' }}
        class="h-10 w-full rounded-lg border border-line bg-white px-3 text-sm placeholder:text-faint @error($name) border-status-bad @enderror">
    @error($name) <p class="mt-1 text-xs text-status-bad">{{ $message }}</p> @enderror
</div>
