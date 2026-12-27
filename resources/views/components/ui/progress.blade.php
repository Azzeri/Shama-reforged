@props(['value' => 0, 'total' => 0, 'second' => 0, 'thick' => false])

{{-- Progress bar: sage fill for the done part, optional gold part after it (e.g. skipped). --}}
@php
$share = fn ($part) => $total > 0 ? round(min(100, max(0, 100 * $part / $total)), 1) : 0;
@endphp
<span role="img" aria-label="{{ $value }} / {{ $total }}" {{ $attributes->merge(['class' => 'flex overflow-hidden rounded-full bg-sand ' . ($thick ? 'h-2' : 'h-1.5')]) }}>
    <span class="bg-sage" style="width: {{ $share($value) }}%"></span>
    @if ($second > 0)
    <span class="bg-gold" style="width: {{ $share($second) }}%"></span>
    @endif
</span>
