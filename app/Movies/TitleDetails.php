<?php

namespace App\Movies;

/**
 * Everything TMDB knows about one title that the library keeps.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class TitleDetails
{
    /**
     * Constructor
     *
     * @param  list<string>  $genres
     * @param  list<string>  $directors  directors of a film, creators of a series
     * @param  list<string>  $cast  the top-billed actors
     * @param  array<string, mixed>  $providers  the link to the TMDB "where to watch" page and services by kind
     */
    public function __construct(
        public TitleSummary $summary,
        public ?string $imdbId,
        public array $genres,
        public ?int $runtime,
        public ?int $seasons,
        public ?int $episodes,
        public array $providers,
        public ?string $trailerKey,
        public array $directors = [],
        public array $cast = [],
    ) {}
}
