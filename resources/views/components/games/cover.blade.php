@props(['image' => null, 'title' => ''])

{{-- Game cover, 3:4. Without an image: a sand tile with the title in the display font. --}}
<span {{ $attributes->merge(['class' => 'relative block aspect-[3/4] overflow-hidden rounded-[14px] bg-sand']) }}>
    @if ($image)
    <img src="{{ route('games.image', $image) }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover">
    @else
    <span class="absolute inset-x-3 bottom-3 font-fraunces text-[16px] font-semibold leading-tight text-ink">{{ $title }}</span>
    @endif
    {{ $slot }}
</span>
