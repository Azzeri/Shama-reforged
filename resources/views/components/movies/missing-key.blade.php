{{-- Shown where the film database is needed and its key is not set. --}}
<div role="alert" {{ $attributes->merge(['class' => 'rounded-[14px] border border-today-border bg-today px-3.5 py-3 text-[14px] text-today-ink']) }}>
    <p class="font-semibold">{{ __('The film database is not connected') }}</p>
    <p class="mt-0.5">{{ __('Add TMDB_API_KEY (a free key from themoviedb.org) to the .env file to search for titles, see where to watch them and get recommendations.') }}</p>
</div>
