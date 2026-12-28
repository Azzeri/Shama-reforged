@props(['rec', 'services' => []])

{{--
    A suggested title: poster, facts, why it is here, the services it is on, the description and
    the decisions. The recommendations page hides the card as soon as a decision is tapped.
--}}
@use('App\Movies\MovieSeeds')
@use('App\Movies\RatingSource')
@use('App\Movies\RecommendationSection')
@php
$upcoming = $rec->section === RecommendationSection::Upcoming;
$facts = array_filter([
    $upcoming && $rec->release_date
        ? __('release :date', ['date' => $rec->release_date->locale(app()->getLocale())->translatedFormat('j M Y')])
        : $rec->release_date?->year,
    $rec->media_type->label(),
    $rec->rating !== null ? 'TMDB ' . RatingSource::Tmdb->format($rec->rating) : null,
]);
$ref = $rec->reference();
@endphp
<article {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-1.5']) }} data-rec="{{ $ref }}" x-bind:hidden="gone['{{ $ref }}']">
    <a
        href="{{ route('movies.recommendations', ['film' => $ref]) }}"
        x-data
        x-on:click="if ($event.button === 0 && ! ($event.ctrlKey || $event.metaKey || $event.shiftKey || $event.altKey)) { $event.preventDefault(); $dispatch('movie-drawer-open', { ref: @js($ref), title: @js($rec->title), poster: @js(\App\Movies\Poster::url($rec->poster_path)) }) }"
        title="{{ __('Details') }}"
        class="flex flex-col gap-2">
        <x-movies.poster :path="$rec->poster_path" :title="$rec->title" @class(['ring-[3px] ring-forest ring-offset-2 ring-offset-cream' => $services !== []])>
            @if ($services !== [])
            <span class="absolute left-2 top-2 inline-flex items-center rounded-full bg-forest px-[9px] py-[3px] text-[12px] font-bold leading-[1.4] whitespace-nowrap text-surface">{{ __('In subscription') }}</span>
            @endif
        </x-movies.poster>
        <span class="text-[15px] font-semibold leading-snug text-ink">{{ $rec->title }}</span>
    </a>
    <span class="text-[13px] leading-snug text-muted">{{ implode(' · ', $facts) }}</span>
    <x-movies.services :services="$services" />
    @foreach (MovieSeeds::reasons($rec->seeds) as $reason)
    <span class="text-[13px] font-medium leading-snug text-forest">{{ $reason }}</span>
    @endforeach
    @if ($rec->overview)
    <button type="button" x-data="{ open: false }" x-on:click="open = ! open" x-bind:aria-expanded="open" class="text-left text-[13px] leading-relaxed text-ink-soft" x-bind:class="open ? '' : 'line-clamp-3'">{{ $rec->overview }}</button>
    @endif
    <a href="{{ $rec->trailerUrl() }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 self-start text-[13px] font-semibold text-terracotta"><span aria-hidden="true">▶</span>{{ __('Trailer') }}</a>
    <x-movies.mark :ref="$ref" :title="$rec->title" class="mt-auto pt-1.5" />
</article>
