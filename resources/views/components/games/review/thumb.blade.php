@props(['game'])

{{-- Small cover for list rows; without an image a sand tile with the first letter of the title. --}}
<span {{ $attributes->merge(['class' => 'relative block aspect-[3/4] w-9 shrink-0 overflow-hidden rounded-[6px] bg-sand']) }}>
    @if ($game['coverUrl'])
    <img src="{{ route('games.image', basename($game['coverUrl'])) }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover">
    @else
    <span aria-hidden="true" class="absolute inset-0 flex items-center justify-center font-fraunces text-[15px] font-semibold text-ink-soft">{{ mb_strtoupper(mb_substr($game['title'], 0, 1)) }}</span>
    @endif
</span>
