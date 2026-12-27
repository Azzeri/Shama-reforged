@props(['reviews' => null])

{{-- Review links (or the trailer before the release), opened in a new tab. $reviews comes from CardFacts::reviewLinks(). --}}
@if ($reviews)
<span {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-x-3 gap-y-1']) }}>
    <span class="text-muted">{{ $reviews['label'] }}</span>
    @foreach ($reviews['links'] as $label => $url)
    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-9 items-center gap-0.5 font-semibold text-terracotta">{{ $label }} <x-icon.arrow-up-right class="size-3.5" /></a>
    @endforeach
</span>
@endif
