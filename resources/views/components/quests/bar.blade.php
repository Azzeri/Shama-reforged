@props(['done', 'total', 'second' => null, 'thick' => false])

{{--
    Progress bar driven by Alpine: $done, $total and $second are JavaScript
    expressions (sage fill for done, optional gold part for skipped).
--}}
<span role="img" :aria-label="({{ $done }}) + ' / ' + ({{ $total }})" {{ $attributes->merge(['class' => 'flex overflow-hidden rounded-full bg-sand ' . ($thick ? 'h-2' : 'h-1.5')]) }}>
    <span class="bg-sage transition-[width] duration-200" :style="'width:' + share({{ $done }}, {{ $total }}) + '%'"></span>
    @if ($second)
    <span class="bg-gold transition-[width] duration-200" :style="'width:' + share({{ $second }}, {{ $total }}) + '%'"></span>
    @endif
</span>
