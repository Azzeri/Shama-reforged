@props(['title', 'compact' => false])

{{-- Ratings from outside sources; a source without data is not shown. --}}
@use('App\Movies\RatingSource')
@if ($title->ratings)
<section aria-label="{{ __('Ratings') }}" {{ $attributes->class(['grid grid-cols-2 gap-3', 'lg:grid-cols-4' => ! $compact]) }}>
    @foreach (RatingSource::cases() as $source)
    @if ($title->externalRating($source) !== null)
    <x-ui.stat :label="$source->label()" :value="$source->format($title->externalRating($source))" :hint="$source->scale() ?: null" :tone="$source === RatingSource::Tmdb ? 'terracotta' : 'ink'" @class(['lg:px-3.5! lg:py-3!' => $compact]) />
    @endif
    @endforeach
</section>
@endif
