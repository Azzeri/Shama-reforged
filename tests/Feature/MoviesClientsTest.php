<?php

use App\Movies\MediaType;
use App\Movies\MovieSourceUnavailable;
use App\Movies\Omdb\OmdbClient;
use App\Movies\RatingSource;
use App\Movies\Tmdb\TmdbClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../Fixtures/movies.php';

/**
 * Tests for {@see TmdbClient} and {@see OmdbClient}: the requests they send and how they read the answers.
 *
 * @author Mariusz Waloszczyk
 */
beforeEach(function () {
    moviesWithKeys();
    Http::preventStrayRequests();
});

test('the search asks for Polish data with the v3 key and keeps films and series only', function () {
    Http::fake([MOVIES_TMDB.'search/multi*' => Http::response(moviesTmdbPage([
        moviesTmdbMovie(27205, 'Incepcja', ['media_type' => 'movie']),
        ['id' => 525, 'media_type' => 'person', 'name' => 'Christopher Nolan'],
        moviesTmdbSeries(1396, 'Breaking Bad', ['media_type' => 'tv', 'first_air_date' => '', 'vote_count' => 0]),
    ]))]);

    $found = app(TmdbClient::class)->search('incepcja');

    expect($found)->toHaveCount(2)
        ->and($found[0]->type)->toBe(MediaType::Movie)
        ->and($found[0]->title)->toBe('Incepcja')
        ->and($found[0]->year())->toBe('2010')
        ->and($found[0]->rating)->toBe(8.4)
        ->and($found[1]->type)->toBe(MediaType::Series)
        ->and($found[1]->title)->toBe('Breaking Bad')
        ->and($found[1]->releaseDate)->toBeNull()
        ->and($found[1]->rating)->toBeNull();

    Http::assertSent(fn (Request $request): bool => $request['query'] === 'incepcja'
        && $request['language'] === 'pl-PL'
        && str_contains($request->url(), 'api_key=tmdb-test-key')
        && ! $request->hasHeader('Authorization'));
});

test('a v4 read access token goes into the Authorization header', function () {
    config(['movies.tmdb_api_key' => 'eyJhbGciOiJIUzI1NiJ9.eyJhdWQiOiJ4In0.signature']);
    Http::fake([MOVIES_TMDB.'*' => Http::response(moviesTmdbPage([]))]);

    app(TmdbClient::class)->search('incepcja');

    Http::assertSent(fn (Request $request): bool => $request->hasHeader(
        'Authorization',
        'Bearer eyJhbGciOiJIUzI1NiJ9.eyJhdWQiOiJ4In0.signature',
    ) && ! str_contains($request->url(), 'api_key'));
});

test('film details carry the facts, the Polish services by kind and the best trailer', function () {
    Http::fake([MOVIES_TMDB.'movie/27205*' => Http::response(moviesTmdbMovieDetails())]);

    $details = app(TmdbClient::class)->details(MediaType::Movie, 27205);

    expect($details->summary->title)->toBe('Incepcja')
        ->and($details->summary->originalTitle)->toBe('Inception')
        ->and($details->imdbId)->toBe('tt1375666')
        ->and($details->genres)->toBe(['Akcja', 'Sci-Fi'])
        ->and($details->runtime)->toBe(148)
        ->and($details->seasons)->toBeNull()
        ->and($details->trailerKey)->toBe('official-en')
        ->and($details->directors)->toBe(['Christopher Nolan'])
        ->and($details->cast)
        ->toBe(['Leonardo DiCaprio', 'Joseph Gordon-Levitt', 'Ken Watanabe', 'Tom Hardy', 'Elliot Page'])
        ->and($details->providers['link'])->toContain('locale=PL')
        ->and(array_column($details->providers['flatrate'], 'name'))->toBe(['Netflix', 'HBO Max'])
        ->and($details->providers['flatrate'][0])
        ->toBe(['id' => MOVIES_NETFLIX, 'name' => 'Netflix', 'logo' => '/logo-8.jpg'])
        ->and(array_column($details->providers['buy'], 'name'))->toBe(['Google Play', 'Apple TV Store'])
        ->and($details->providers['free'])->toBe([]);

    Http::assertSent(fn (Request $request): bool => $request['include_video_language'] !== null
        && $request['append_to_response'] === 'external_ids,watch/providers,videos,credits'
        && $request['include_video_language'] === 'pl,en,null');
});

test('series details take the IMDb id from the external ids and count seasons and episodes', function () {
    Http::fake([MOVIES_TMDB.'tv/1396*' => Http::response(moviesTmdbSeriesDetails())]);

    $details = app(TmdbClient::class)->details(MediaType::Series, 1396);

    expect($details->summary->title)->toBe('Breaking Bad')
        ->and($details->summary->releaseDate)->toBe('2008-01-20')
        ->and($details->imdbId)->toBe('tt0903747')
        ->and($details->seasons)->toBe(5)
        ->and($details->episodes)->toBe(62)
        ->and($details->runtime)->toBeNull()
        ->and($details->trailerKey)->toBeNull()
        ->and($details->directors)->toBe(['Vince Gilligan'])
        ->and($details->cast)->toBe(['Bryan Cranston', 'Aaron Paul'])
        ->and($details->providers['flatrate'])->toBe([]);
});

test('a title without a Polish description gets the English one', function () {
    Http::fake(fn (Request $request) => Http::response(
        $request['language'] === 'en-US'
            ? ['id' => 27205, 'overview' => 'A thief who steals corporate secrets.']
            : ['overview' => ''] + moviesTmdbMovieDetails(),
    ));

    $details = app(TmdbClient::class)->details(MediaType::Movie, 27205);

    expect($details->summary->overview)->toBe('A thief who steals corporate secrets.')
        ->and($details->summary->title)->toBe('Incepcja');
});

test('the list of services joins films and series without repeats, in the Polish order', function () {
    Http::fake([
        MOVIES_TMDB.'watch/providers/movie*' => Http::response(['results' => [
            moviesTmdbProvider(MOVIES_HBO, 'HBO Max') + ['display_priorities' => ['PL' => 5, 'US' => 1]],
            moviesTmdbProvider(MOVIES_NETFLIX, 'Netflix') + ['display_priorities' => ['PL' => 0, 'US' => 2]],
        ]]),
        MOVIES_TMDB.'watch/providers/tv*' => Http::response(['results' => [
            moviesTmdbProvider(MOVIES_NETFLIX, 'Netflix') + ['display_priorities' => ['PL' => 0]],
            moviesTmdbProvider(337, 'Disney Plus') + ['display_priorities' => ['PL' => 3]],
        ]]),
    ]);

    $services = app(TmdbClient::class)->services();

    expect(array_column($services, 'name'))->toBe(['Netflix', 'Disney Plus', 'HBO Max'])
        ->and($services[0])
        ->toBe(['id' => MOVIES_NETFLIX, 'name' => 'Netflix', 'logo' => '/logo-8.jpg', 'priority' => 0]);

    Http::assertSent(fn (Request $request): bool => $request['watch_region'] === 'PL');
});

test('classics are asked for by rating, votes and the latest release day', function () {
    $page = moviesTmdbPage([moviesTmdbSeries(1398, 'Rodzina Soprano')]);
    Http::fake([MOVIES_TMDB.'discover/tv*' => Http::response($page)]);

    $classics = app(TmdbClient::class)->classics(MediaType::Series, '2006-12-27', 7.5, 500, 2);

    expect($classics)->toHaveCount(1)->and($classics[0]->type)->toBe(MediaType::Series);

    Http::assertSent(fn (Request $request): bool => $request['sort_by'] === 'vote_average.desc'
        && $request['vote_count.gte'] === '500'
        && $request['vote_average.gte'] === '7.5'
        && $request['first_air_date.lte'] === '2006-12-27');
    Http::assertSentCount(1);
});

test('subscription services of many titles are read at once and a failed answer is left out', function () {
    Http::fake([
        MOVIES_TMDB.'movie/1/watch/providers*' => Http::response(
            moviesTmdbWatch([moviesTmdbProvider(MOVIES_NETFLIX, 'Netflix')]),
        ),
        MOVIES_TMDB.'tv/2/watch/providers*' => Http::response(['id' => 2, 'results' => []]),
        MOVIES_TMDB.'movie/3/watch/providers*' => Http::response([], 500),
    ]);
    $client = app(TmdbClient::class);
    Http::fake([MOVIES_TMDB.'search/multi*' => Http::response(moviesTmdbPage([
        moviesTmdbMovie(1, 'One', ['media_type' => 'movie']),
        moviesTmdbSeries(2, 'Two', ['media_type' => 'tv']),
        moviesTmdbMovie(3, 'Three', ['media_type' => 'movie']),
    ]))]);

    $services = $client->subscriptionServices($client->search('x'));

    expect($services)->toHaveKeys(['movie-1', 'tv-2'])
        ->not->toHaveKey('movie-3')
        ->and(array_column($services['movie-1'], 'name'))->toBe(['Netflix'])
        ->and($services['tv-2'])->toBe([]);
});

test('without the key and on a refused request the film database is reported as unavailable', function () {
    config(['movies.tmdb_api_key' => null]);
    expect(app(TmdbClient::class)->configured())->toBeFalse()
        ->and(fn () => app(TmdbClient::class)->search('x'))->toThrow(MovieSourceUnavailable::class);

    moviesWithKeys();
    Http::fake([MOVIES_TMDB.'*' => Http::response(['status_code' => 7, 'status_message' => 'Invalid API key'], 401)]);
    expect(fn () => app(TmdbClient::class)->search('x'))->toThrow(MovieSourceUnavailable::class, '401');
});

test('OMDb ratings are read by IMDb id for each source', function () {
    Http::fake([MOVIES_OMDB => Http::response(moviesOmdbTitle())]);

    $ratings = app(OmdbClient::class)->ratings('tt1375666');

    expect($ratings)->toBe([
        RatingSource::Imdb->value => 8.8,
        RatingSource::RottenTomatoes->value => 86,
        RatingSource::Metacritic->value => 74,
    ]);
    Http::assertSent(fn (Request $request): bool => $request['i'] === 'tt1375666'
        && $request['apikey'] === 'omdb-test-key');
});

test('OMDb sources without data are left out and an unknown title gives nothing', function () {
    Http::fake([MOVIES_OMDB => Http::sequence()
        ->push(['Ratings' => [], 'Metascore' => 'N/A', 'imdbRating' => '7.1', 'Response' => 'True'])
        ->push(['Response' => 'False', 'Error' => 'Incorrect IMDb ID.'])]);

    expect(app(OmdbClient::class)->ratings('tt1'))->toBe([RatingSource::Imdb->value => 7.1])
        ->and(app(OmdbClient::class)->ratings('tt2'))->toBeNull();
});

test('without the OMDb key nothing is asked', function () {
    config(['movies.omdb_api_key' => null]);
    Http::fake();

    expect(app(OmdbClient::class)->ratings('tt1375666'))->toBeNull();
    Http::assertNothingSent();
});
