@props(['current', 'counts', 'route', 'tabs' => null])
{{-- Tab status pengajuan dengan jumlah; "Menunggu" diberi penanda merah bila ada isinya. --}}
@php($tabs ??= ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'all' => 'Semua'])
<nav class="rise rise-1 mb-4 flex flex-wrap gap-2" aria-label="Status">
    @foreach ($tabs as $value => $label)
        @php($n = $value === 'all' ? collect($counts)->sum() : (int) ($counts[$value] ?? 0))
        <a href="{{ route($route, ['status' => $value]) }}" @if ($current === $value) aria-current="page" @endif
            class="inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 transition-colors {{ $current === $value ? 'bg-primary text-white ring-primary' : 'bg-white text-neutral-dark ring-line hover:bg-primary-soft' }}">
            {{ $label }}
            <span @class(['rounded-full px-1.5 text-xs font-semibold tabular-nums',
                'bg-status-bad text-white' => $value === 'pending' && $n > 0 && $current !== $value,
                'bg-white/20' => $current === $value,
                'text-muted' => $current !== $value && ! ($value === 'pending' && $n > 0)])>{{ $n }}</span>
        </a>
    @endforeach
</nav>
