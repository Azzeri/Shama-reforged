@props(['path' => null, 'title' => '', 'size' => \App\Movies\Poster::TILE])

{{-- Film poster, 2:3, straight from the TMDB image server. Without an image: a sand tile with the title. --}}
@php($url = \App\Movies\Poster::url($path, $size))
<span {{ $attributes->merge(['class' => 'relative block aspect-[2/3] overflow-hidden rounded-[14px] bg-sand']) }}>
    @if ($url)
    <img src="{{ $url }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" class="absolute inset-0 size-full object-cover">
    @else
    <span class="absolute inset-x-3 bottom-3 font-fraunces text-[16px] font-semibold leading-tight text-ink">{{ $title }}</span>
    @endif
    {{ $slot }}
</span>
