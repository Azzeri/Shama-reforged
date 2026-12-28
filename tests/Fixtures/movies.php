<?php

use App\Models\MovieService;
use App\Models\MovieTitle;
use App\Movies\MediaType;
use App\Movies\Shelf;
use App\Movies\Viewer;
use Illuminate\Support\Facades\Http;

/**
 * Answers of TMDB and OMDb in the shape their documentation and live responses have,
 * shared by the films and series tests.
 *
 * @author Mariusz Waloszczyk
 */
const MOVIES_TMDB = 'https://api.themoviedb.org/3/';
const MOVIES_OMDB = 'https://www.omdbapi.com/*';
const MOVIES_NETFLIX = 8;
const MOVIES_HBO = 1899;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function moviesTmdbMovie(int $id, string $title, array $overrides = []): array
{
    return $overrides + [
        'adult' => false,
        'backdrop_path' => '/backdrop.jpg',
        'genre_ids' => [28, 878],
        'id' => $id,
        'original_language' => 'en',
        'original_title' => $title.' (original)',
        'overview' => 'Opis filmu '.$title.'.',
        'popularity' => 80.9,
        'poster_path' => "/poster-{$id}.jpg",
        'release_date' => '2010-07-15',
        'title' => $title,
        'video' => false,
        'vote_average' => 8.369,
        'vote_count' => 41170,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function moviesTmdbSeries(int $id, string $name, array $overrides = []): array
{
    return $overrides + [
        'adult' => false,
        'genre_ids' => [18, 80],
        'id' => $id,
        'origin_country' => ['US'],
        'original_language' => 'en',
        'original_name' => $name,
        'overview' => 'Opis serialu '.$name.'.',
        'popularity' => 120.5,
        'poster_path' => "/series-{$id}.jpg",
        'first_air_date' => '2008-01-20',
        'name' => $name,
        'vote_average' => 8.9,
        'vote_count' => 15000,
    ];
}

/**
 * @param  list<array<string, mixed>>  $results
 * @return array<string, mixed>
 */
function moviesTmdbPage(array $results): array
{
    return ['page' => 1, 'results' => $results, 'total_pages' => 1, 'total_results' => count($results)];
}

/**
 * @return array<string, mixed>
 */
function moviesTmdbProvider(int $id, string $name, int $priority = 1): array
{
    return [
        'logo_path' => "/logo-{$id}.jpg",
        'provider_id' => $id,
        'provider_name' => $name,
        'display_priority' => $priority,
    ];
}

/**
 * The "watch/providers" answer: services by country and kind.
 *
 * @param  list<array<string, mixed>>  $flatrate
 * @return array<string, mixed>
 */
function moviesTmdbWatch(array $flatrate, int $id = 27205): array
{
    return [
        'id' => $id,
        'results' => [
            'US' => ['link' => 'https://www.themoviedb.org/movie/us', 'flatrate' => [moviesTmdbProvider(15, 'Hulu')]],
            'PL' => [
                'link' => 'https://www.themoviedb.org/movie/27205-inception/watch?locale=PL',
                'flatrate' => $flatrate,
                'rent' => [moviesTmdbProvider(2, 'Apple TV Store', 4)],
                'buy' => [moviesTmdbProvider(2, 'Apple TV Store', 4), moviesTmdbProvider(3, 'Google Play', 2)],
            ],
        ],
    ];
}

/**
 * Details of the film "Incepcja" with the appended external ids, providers and videos.
 *
 * @param  list<array<string, mixed>>|null  $flatrate
 * @return array<string, mixed>
 */
function moviesTmdbMovieDetails(?array $flatrate = null, int $id = 27205, string $title = 'Incepcja'): array
{
    $flatrate ??= [moviesTmdbProvider(MOVIES_HBO, 'HBO Max', 9), moviesTmdbProvider(MOVIES_NETFLIX, 'Netflix', 0)];

    return [
        ...moviesTmdbMovie($id, $title, ['original_title' => 'Inception']),
        'genres' => [['id' => 28, 'name' => 'Akcja'], ['id' => 878, 'name' => 'Sci-Fi']],
        'imdb_id' => 'tt1375666',
        'runtime' => 148,
        'status' => 'Released',
        'external_ids' => ['imdb_id' => 'tt1375666', 'wikidata_id' => 'Q25188'],
        'watch/providers' => moviesTmdbWatch($flatrate, $id),
        'videos' => ['results' => [
            ['iso_639_1' => 'en', 'key' => 'teaser-en', 'site' => 'YouTube', 'type' => 'Teaser', 'official' => true],
            ['iso_639_1' => 'en', 'key' => 'fan-en', 'site' => 'YouTube', 'type' => 'Trailer', 'official' => false],
            ['iso_639_1' => 'en', 'key' => 'official-en', 'site' => 'YouTube', 'type' => 'Trailer', 'official' => true],
            ['iso_639_1' => 'pl', 'key' => 'vimeo-pl', 'site' => 'Vimeo', 'type' => 'Trailer', 'official' => true],
            ['iso_639_1' => 'en', 'key' => 'clip-en', 'site' => 'YouTube', 'type' => 'Clip', 'official' => true],
        ]],
        'credits' => [
            'cast' => [
                ['name' => 'Joseph Gordon-Levitt', 'character' => 'Arthur', 'order' => 1],
                ['name' => 'Leonardo DiCaprio', 'character' => 'Cobb', 'order' => 0],
                ['name' => 'Ken Watanabe', 'character' => 'Saito', 'order' => 2],
                ['name' => 'Tom Hardy', 'character' => 'Eames', 'order' => 3],
                ['name' => 'Elliot Page', 'character' => 'Ariadne', 'order' => 4],
                ['name' => 'Dileep Rao', 'character' => 'Yusuf', 'order' => 5],
            ],
            'crew' => [
                ['name' => 'Hans Zimmer', 'job' => 'Original Music Composer', 'department' => 'Sound'],
                ['name' => 'Christopher Nolan', 'job' => 'Director', 'department' => 'Directing'],
                ['name' => 'Christopher Nolan', 'job' => 'Writer', 'department' => 'Writing'],
            ],
        ],
    ];
}

/**
 * Details of the series "Breaking Bad": the IMDb id comes only with the external ids.
 *
 * @return array<string, mixed>
 */
function moviesTmdbSeriesDetails(): array
{
    return [
        ...moviesTmdbSeries(1396, 'Breaking Bad'),
        'genres' => [['id' => 18, 'name' => 'Dramat']],
        'number_of_seasons' => 5,
        'number_of_episodes' => 62,
        'episode_run_time' => [],
        'external_ids' => ['imdb_id' => 'tt0903747', 'tvdb_id' => 81189],
        'watch/providers' => ['results' => []],
        'videos' => ['results' => []],
        'created_by' => [['id' => 66633, 'name' => 'Vince Gilligan']],
        'credits' => [
            'cast' => [['name' => 'Bryan Cranston', 'order' => 0], ['name' => 'Aaron Paul', 'order' => 1]],
            'crew' => [['name' => 'Michelle MacLaren', 'job' => 'Director']],
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function moviesOmdbTitle(): array
{
    return [
        'Title' => 'Inception',
        'Year' => '2010',
        'Ratings' => [
            ['Source' => 'Internet Movie Database', 'Value' => '8.8/10'],
            ['Source' => 'Rotten Tomatoes', 'Value' => '86%'],
            ['Source' => 'Metacritic', 'Value' => '74/100'],
        ],
        'Metascore' => '74',
        'imdbRating' => '8.8',
        'imdbVotes' => '2,700,000',
        'imdbID' => 'tt1375666',
        'Type' => 'movie',
        'Response' => 'True',
    ];
}

function moviesWithKeys(): void
{
    config(['movies.tmdb_api_key' => 'tmdb-test-key', 'movies.omdb_api_key' => 'omdb-test-key']);
}

/**
 * A library title written straight to the database.
 *
 * @param  array<string, mixed>  $attributes
 */
function moviesTitle(string $title, Shelf $shelf = Shelf::WantTogether, array $attributes = []): MovieTitle
{
    static $nextId = 1000;
    [$me, $partner] = $shelf->states();

    return MovieTitle::query()->create($attributes + [
        'tmdb_id' => ++$nextId,
        'media_type' => MediaType::Movie,
        'title' => $title,
        'release_date' => '2010-07-15',
        'refreshed_at' => '2026-12-20 10:00:00',
        Viewer::Me->stateColumn() => $me,
        Viewer::Partner->stateColumn() => $partner,
    ]);
}

/**
 * The stored "where to watch" data of a title with the given subscription services.
 *
 * @param  array<int, string>  $flatrate  provider id => name
 * @return array<string, mixed>
 */
function moviesProviders(array $flatrate): array
{
    $services = [];
    foreach ($flatrate as $id => $name) {
        $services[] = ['id' => $id, 'name' => $name, 'logo' => "/logo-{$id}.jpg"];
    }

    return [
        'link' => 'https://www.themoviedb.org/movie/1/watch?locale=PL',
        'flatrate' => $services,
        'rent' => [],
        'buy' => [],
    ];
}

function moviesService(int $providerId, string $name, bool $subscribed = true): MovieService
{
    return MovieService::query()->create([
        'provider_id' => $providerId,
        'name' => $name,
        'logo_path' => "/logo-{$providerId}.jpg",
        'priority' => $providerId,
        'subscribed' => $subscribed,
    ]);
}

/**
 * Fakes both services for adding "Incepcja": TMDB details and OMDb ratings.
 */
function moviesFakeIncepcja(): void
{
    Http::fake([
        MOVIES_TMDB.'movie/27205*' => Http::response(moviesTmdbMovieDetails()),
        MOVIES_OMDB => Http::response(moviesOmdbTitle()),
    ]);
}
