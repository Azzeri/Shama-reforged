@props(['title', 'services' => []])

{{-- One title in the library grid: poster, title, facts, shelves, own ratings and the subscription mark. --}}
@use('App\Movies\RatingSource')
@use('App\Movies\Viewer')
@php
$tmdb = $title->externalRating(RatingSource::Tmdb);
$facts = array_filter([$title->year(), $title->media_type->label(), $tmdb !== null ? 'TMDB ' . RatingSource::Tmdb->format($tmdb) : null]);
$own = [];
foreach (Viewer::cases() as $viewer) {
    if ($title->ownRating($viewer) !== null) {
        $own[] = $viewer->label() . ' ' . $title->ownRating($viewer);
    }
}
@endphp
<a
    href="{{ route('movies.show', $title) }}"
    x-data
    x-on:click="if ($event.button === 0 && ! ($event.ctrlKey || $event.metaKey || $event.shiftKey || $event.altKey)) { $event.preventDefault(); $dispatch('movie-drawer-open', { ref: @js($title->reference()), title: @js($title->title), poster: @js(\App\Movies\Poster::url($title->poster_path)) }) }"
    {{ $attributes->merge(['class' => 'group flex min-w-0 flex-col gap-2']) }}>
    <x-movies.poster :path="$title->poster_path" :title="$title->title" @class(['ring-[3px] ring-forest ring-offset-2 ring-offset-cream' => $services !== []])>
        @if ($services !== [])
        <span class="absolute left-2 top-2 inline-flex items-center rounded-full bg-forest px-[9px] py-[3px] text-[12px] font-bold leading-[1.4] whitespace-nowrap text-surface">{{ __('In subscription') }}</span>
        @endif
    </x-movies.poster>
    <span class="text-[15px] font-semibold leading-snug text-ink">{{ $title->title }}</span>
    <span class="text-[13px] leading-snug text-muted">{{ implode(' · ', $facts) }}</span>
    <x-movies.shelves :title="$title" />
    @if ($own !== [])
    <span class="text-[13px] font-semibold leading-snug text-ink-soft">★ {{ implode(' · ', $own) }}</span>
    @endif
    <x-movies.services :services="$services" />
</a>
