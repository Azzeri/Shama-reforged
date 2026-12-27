@props(['label', 'have', 'all', 'tone' => 'plain'])

{{--
    One completeness row: label, bar, "have/all". Tones: check = sage when nothing is
    missing and gold otherwise (required data), plain = neutral (optional history).
--}}
@php
$share = $all > 0 ? round(100 * $have / $all, 1) : 0;
$fill = $tone === 'check' ? ($have === $all ? 'bg-sage' : 'bg-gold') : 'bg-muted';
@endphp
<div {{ $attributes->merge(['class' => 'grid grid-cols-[minmax(0,9.5rem)_minmax(0,1fr)_auto] items-center gap-3 text-[14px]']) }}>
    <span class="text-ink">{{ $label }}</span>
    <span role="img" aria-label="{{ $have }} / {{ $all }}" class="flex h-1.5 overflow-hidden rounded-full bg-sand">
        <span class="{{ $fill }}" style="width: {{ $share }}%"></span>
    </span>
    <span class="min-w-[4.5rem] text-right text-[13px] tabular-nums text-muted">{{ $have }}/{{ $all }}</span>
</div>
