@props(['color' => 'gray', 'label' => null])

{{-- Pil status: latar pastel + titik warna kuat, selaras dengan aplikasi HP. --}}
@php($styles = [
    'green' => ['bg-status-ok-soft text-status-ok', 'bg-status-ok'],
    'yellow' => ['bg-status-warn-soft text-status-warn', 'bg-status-warn'],
    'red' => ['bg-status-bad-soft text-status-bad', 'bg-status-bad'],
    'gray' => ['bg-status-off-soft text-muted', 'bg-status-off'],
    'blue' => ['bg-status-info-soft text-status-info', 'bg-status-info'],
])
@php([$pill, $dot] = $styles[$color] ?? $styles['gray'])
<span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium {{ $pill }}">
    <span class="status-dot h-1.5 w-1.5 {{ $dot }}"></span>
    {{ $label ?? $slot }}
</span>
