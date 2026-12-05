@props(['color' => 'gray', 'label' => null])

{{-- Ciri khas: titik status kecil + teks tenang, warna sama dengan aplikasi HP. --}}
@php($dots = [
    'green' => 'bg-status-ok',
    'yellow' => 'bg-status-warn',
    'red' => 'bg-status-bad',
    'gray' => 'bg-status-off',
    'blue' => 'bg-primary',
])
<span class="inline-flex items-center gap-1.5 whitespace-nowrap text-xs font-medium text-neutral-dark">
    <span class="status-dot {{ $dots[$color] ?? $dots['gray'] }}"></span>
    {{ $label ?? $slot }}
</span>
