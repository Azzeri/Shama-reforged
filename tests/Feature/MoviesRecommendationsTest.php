<?php

use App\Mail\NewOnSubscriptions;
use App\Models\MovieAvailability;
use App\Models\MovieDismissal;
use App\Models\MovieRecommendation;
use App\Models\MovieTitle;
use App\Models\Setting;
use App\Models\User;
use App\Movies\Library;
use App\Movies\MediaType;
use App\Movies\Recommendations;
use App\Movies\RecommendationSection;
use App\Movies\Shelf;
use App\Movies\SubscriptionWatch;
use App\Movies\Viewer;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

use function Illuminate\Support\defer;

require_once __DIR__.'/../Fixtures/movies.php';

/**
 * Tests for the films and series recommendations, the daily refresh command and the
 * "new in your subscriptions" notice.
 *
 * @author Mariusz Waloszczyk
 */
beforeEach(function () {
    app()->setLocale('pl');
    moviesWithKeys();
    config(['movies.mail_to' => 'owner@example.test']);
    Http::preventStrayRequests();
    $this->travelTo('2026-12-27 12:00:00');
    $this->actingAs(User::factory()->create(['modules' => ['entertainment']]));
});

/**
 * @param  array<string, mixed>  $attributes
 */
function moviesRecommendation(
    int $tmdbId,
    string $title,
    RecommendationSection $section = RecommendationSection::ForYou,
    array $attributes = [],
): MovieRecommendation {
    Setting::put('movies.recommendations_at', now()->toIso8601String());

    return MovieRecommendation::query()->create($attributes + [
        'tmdb_id' => $tmdbId,
        'media_type' => MediaType::Movie,
        'section' => $section,
        'score' => 100 - $tmdbId,
        'title' => $title,
        'release_date' => '2014-11-05',
        'poster_path' => "/poster-{$tmdbId}.jpg",
        'overview' => 'Opis.',
        'rating' => 8.4,
        'computed_at' => now(),
    ]);
}

/**
 * Fakes every TMDB list the rebuild reads; similar titles differ per seed.
 *
 * @param  array<string, list<array<string, mixed>>>  $lists  path fragment => results
 */
function moviesFakeLists(array $lists = []): void
{
    Http::fake(function (Request $request) use ($lists) {
        $path = str_replace(MOVIES_TMDB, '', strtok($request->url(), '?'));
        if (str_ends_with($path, '/watch/providers')) {
            return Http::response(moviesTmdbWatch($lists[$path] ?? []));
        }

        return Http::response(moviesTmdbPage((int) ($request['page'] ?? 1) === 1 ? ($lists[$path] ?? []) : []));
    });
}

test('the page lists the cached sections with the reason and the trailer search', function () {
    $seeds = ['watched' => ['Incepcja'], 'wanted' => ['Tenet']];
    moviesRecommendation(1, 'Interstellar', attributes: ['seeds' => $seeds]);
    moviesRecommendation(2, 'Nowy film', RecommendationSection::NewReleases);
    moviesRecommendation(3, 'Zapowiedziany', RecommendationSection::Upcoming, ['release_date' => '2027-03-05']);
    moviesRecommendation(4, 'Ojciec chrzestny', RecommendationSection::Classics);

    $this->get(route('movies.recommendations'))
        ->assertOk()
        ->assertSeeInOrder([
            'Może Was zainteresować', 'Interstellar', 'TMDB 8,4',
            'bo oglądaliście: Incepcja', 'bo chcecie obejrzeć: Tenet',
            'Nowości', 'Nowy film',
            'Zapowiedzi', 'Zapowiedziany', 'premiera 5 mar 2027',
            'Klasyki', 'Ojciec chrzestny',
        ])
        ->assertSee('https://image.tmdb.org/t/p/w342/poster-1.jpg')
        ->assertSee('search_query=Interstellar%202014%20zwiastun', false);
});

test('the rebuild ranks similar titles by seeds and rating without library, dismissed and weak ones', function () {
    $liked = moviesTitle('Incepcja', Shelf::WatchedTogether, ['tmdb_id' => 27205, 'rating_partner' => 8]);
    $wanted = moviesTitle('Tenet', Shelf::WantMe, ['tmdb_id' => 577922]);
    moviesTitle('Nieoceniony', Shelf::WatchedTogether, ['tmdb_id' => 5, 'rating_me' => 6]);
    MovieDismissal::query()->create(['tmdb_id' => 30, 'media_type' => MediaType::Movie, 'title' => 'Odrzucony']);

    moviesFakeLists([
        'movie/27205/recommendations' => [
            moviesTmdbMovie(10, 'Interstellar', ['vote_average' => 8.4]),
            moviesTmdbMovie(11, 'Prestiż', ['vote_average' => 8.2]),
            moviesTmdbMovie(577922, 'Tenet'),
            moviesTmdbMovie(30, 'Odrzucony'),
            moviesTmdbMovie(31, 'Słaby', ['vote_average' => 5.1]),
            moviesTmdbMovie(32, 'Niszowy', ['vote_count' => 12]),
        ],
        'movie/577922/recommendations' => [
            moviesTmdbMovie(11, 'Prestiż', ['vote_average' => 8.2]),
            moviesTmdbMovie(12, 'Dunkierka', ['vote_average' => 7.5]),
        ],
    ]);

    app(Recommendations::class)->rebuild();

    $forYou = MovieRecommendation::query()
        ->where('section', RecommendationSection::ForYou)
        ->orderByDesc('score')
        ->get();
    expect($forYou->pluck('title')->all())->toBe(['Prestiż', 'Interstellar', 'Dunkierka'])
        ->and($forYou[0]->seeds)->toBe(['watched' => ['Incepcja'], 'wanted' => ['Tenet']])
        ->and($forYou[2]->seeds)->toBe(['wanted' => ['Tenet']])
        ->and(app(Recommendations::class)->computedAt()?->toDateString())->toBe('2026-12-27');

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'movie/5/recommendations'));
    expect([$liked->id, $wanted->id])->each->toBeInt();
});

test('the rebuild fills new releases, upcoming films and classics', function () {
    moviesFakeLists([
        'movie/now_playing' => [
            moviesTmdbMovie(40, 'W kinach', ['popularity' => 50, 'release_date' => '2026-12-10']),
            moviesTmdbMovie(41, 'Kiepski w kinach', ['vote_average' => 4.0]),
        ],
        'tv/on_the_air' => [
            moviesTmdbSeries(50, 'Nowy serial', ['popularity' => 90, 'first_air_date' => '2026-03-01']),
            moviesTmdbSeries(51, 'Telenowela od lat', ['first_air_date' => '1999-01-01']),
        ],
        'movie/upcoming' => [
            moviesTmdbMovie(60, 'Za pół roku', ['release_date' => '2027-06-01', 'vote_count' => 0]),
            moviesTmdbMovie(61, 'Za tydzień', ['release_date' => '2027-01-03', 'vote_count' => 0]),
            moviesTmdbMovie(62, 'Już wyszedł', ['release_date' => '2026-12-01']),
        ],
        'discover/movie' => [moviesTmdbMovie(70, 'Ojciec chrzestny', ['vote_average' => 8.7])],
        'discover/tv' => [moviesTmdbSeries(71, 'Rodzina Soprano', ['vote_average' => 8.6])],
    ]);

    app(Recommendations::class)->rebuild();
    $sections = array_map(fn ($recs) => $recs->pluck('title')->all(), app(Recommendations::class)->sections());

    expect($sections)->toBe([
        RecommendationSection::ForYou->value => [],
        RecommendationSection::NewReleases->value => ['Nowy serial', 'W kinach'],
        RecommendationSection::Upcoming->value => ['Za tydzień', 'Za pół roku'],
        RecommendationSection::Classics->value => ['Ojciec chrzestny', 'Rodzina Soprano'],
    ]);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'discover/movie')
        && $request['primary_release_date.lte'] === '2006-12-27'
        && $request['vote_count.gte'] === '3000');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'watch/providers'));
});

test('titles on a subscribed service are marked and come first in their section', function () {
    moviesService(MOVIES_NETFLIX, 'Netflix');
    moviesFakeLists([
        'discover/movie' => [
            moviesTmdbMovie(70, 'Najlepszy bez abonamentu', ['vote_average' => 8.9]),
            moviesTmdbMovie(71, 'Gorszy na Netfliksie', ['vote_average' => 7.9]),
        ],
        'movie/71/watch/providers' => [moviesTmdbProvider(MOVIES_NETFLIX, 'Netflix')],
        'movie/70/watch/providers' => [moviesTmdbProvider(MOVIES_HBO, 'HBO Max')],
    ]);

    Livewire::test('pages::movies.recommendations')
        ->call('refresh')
        ->assertSet('error', null)
        ->assertSeeInOrder(['Klasyki', 'W abonamencie', 'Gorszy na Netfliksie', 'Netflix', 'Najlepszy bez abonamentu'])
        ->assertDontSee('HBO Max');

    expect(MovieRecommendation::query()->where('tmdb_id', 71)->sole()->providers)
        ->toBe([['id' => MOVIES_NETFLIX, 'name' => 'Netflix', 'logo' => '/logo-8.jpg']]);
});

test('a section shows twelve titles until more are asked for', function () {
    foreach (range(1, 14) as $id) {
        moviesRecommendation($id, "Klasyk numer {$id}.", RecommendationSection::Classics);
    }

    Livewire::test('pages::movies.recommendations')
        ->assertSee('Klasyk numer 12.')
        ->assertDontSee('Klasyk numer 13.')
        ->call('more', RecommendationSection::Classics->value)
        ->assertSee('Klasyk numer 14.');
});

test('a dismissed title leaves every section, stays out and can be restored', function () {
    moviesRecommendation(1, 'Interstellar');
    moviesRecommendation(1, 'Interstellar', RecommendationSection::Classics);

    $page = Livewire::test('pages::movies.recommendations')->call('dismiss', 'movie-1')->assertReturned([]);
    $dismissal = MovieDismissal::query()->sole();
    expect($dismissal->title)->toBe('Interstellar');
    $page->call('$refresh')->assertDontSee('TMDB 8,4')->assertSee('Odrzucone (1)');

    $page->call('restore', $dismissal->id)->assertSee('TMDB 8,4');
    expect(MovieDismissal::query()->count())->toBe(0);
});

test('the last dismissal is undone and the title returns', function () {
    moviesRecommendation(1, 'Interstellar');

    Livewire::test('pages::movies.recommendations')
        ->call('dismiss', 'movie-1')
        ->call('undo', 'movie-1')
        ->call('$refresh')
        ->assertSee('TMDB 8,4');

    expect(MovieDismissal::query()->count())->toBe(0);
});

test('one tap puts a suggestion on any shelf without the page being drawn again', function (Shelf $shelf) {
    moviesRecommendation(27205, 'Incepcja');
    moviesFakeIncepcja();

    $page = Livewire::test('pages::movies.recommendations')->call('add', 'movie-27205', $shelf->value);

    $title = MovieTitle::query()->sole();
    $page->assertReturned(['id' => $title->id]);
    expect($title->shelves())->toBe([$shelf])
        ->and($page->effects)->not->toHaveKey('html');
    $page->call('$refresh')->assertDontSee('TMDB 8,4');
})->with([
    'we want to watch' => [Shelf::WantTogether],
    'I want to watch' => [Shelf::WantMe],
    'the partner wants' => [Shelf::WantPartner],
    'to check' => [Shelf::ToCheck],
    'already watched together' => [Shelf::WatchedTogether],
    'already watched by me' => [Shelf::WatchedMe],
    'already watched by the partner' => [Shelf::WatchedPartner],
]);

test('the control offers every decision as a labelled one-tap button with the viewers\' initials', function () {
    config(['movies.viewers.me' => 'Mariusz', 'movies.viewers.partner' => 'Natalia']);
    moviesRecommendation(1, 'Interstellar');

    $this->get(route('movies.recommendations'))
        ->assertOk()
        ->assertSeeInOrder([
            'Chcę', "mark(\$el, 'want_together')", 'aria-label="Chcemy obejrzeć: Interstellar"',
            'aria-label="Chce — Mariusz: Interstellar"', 'aria-label="Chce — Natalia: Interstellar"',
            'Widziane', 'aria-label="Obejrzane razem: Interstellar"', "mark(\$el, 'watched_me')", '>M<',
            "mark(\$el, 'watched_partner')", '>N<', "mark(\$el, 'to_check')", 'skip($el)',
            'aria-label="Odrzuć: Interstellar"',
        ], false)
        ->assertDontSee('data-add-menu', false);
});

test('viewers with the same initial are told apart by a longer beginning of the name', function () {
    config(['movies.viewers.me' => 'Mariusz', 'movies.viewers.partner' => 'Marta']);

    expect(Viewer::Me->initial())->toBe('Mari')->and(Viewer::Partner->initial())->toBe('Mart');
});

test('a suggestion is added from its cached data without asking any outside service', function () {
    Http::fake();
    moviesService(MOVIES_NETFLIX, 'Netflix');
    $suggestion = moviesRecommendation(27205, 'Incepcja', attributes: [
        'providers' => [['id' => MOVIES_NETFLIX, 'name' => 'Netflix', 'logo' => '/netflix.jpg']],
    ]);

    $title = app(Library::class)->addSuggested($suggestion, Shelf::WantTogether);

    Http::assertNothingSent();
    expect($title->fresh())
        ->title->toBe('Incepcja')
        ->overview->toBe('Opis.')
        ->poster_path->toBe('/poster-27205.jpg')
        ->ratings->toBe(['tmdb' => 8.4])
        ->imdb_id->toBeNull()
        ->isIncomplete()->toBeTrue()
        ->and($title->release_date?->toDateString())->toBe('2014-11-05')
        ->and($title->subscriptionServices([MOVIES_NETFLIX]))->toHaveCount(1)
        ->and(MovieAvailability::query()->sole()->announced_at)->toBeNull();
    $this->get(route('movies.index'))->assertOk()->assertSee('Incepcja')->assertDontSee('Nowe w Waszych abonamentach');
});

test('the details of an added suggestion are read once the answer has gone out', function () {
    moviesRecommendation(27205, 'Incepcja');
    moviesFakeIncepcja();
    $this->swap(DeferredCallbackCollection::class, new DeferredCallbackCollection);

    Livewire::test('pages::movies.recommendations')->call('add', 'movie-27205', Shelf::WantTogether->value);
    $collected = count(defer());
    Http::assertNothingSent();
    defer()->invoke();

    expect($collected)->toBe(1)
        ->and(MovieTitle::query()->sole())
        ->isIncomplete()->toBeFalse()
        ->imdb_id->toBe('tt1375666')
        ->directors->toBe(['Christopher Nolan'])
        ->ratings->toMatchArray(['imdb' => 8.8]);
});

test('a failing film database does not stop a suggestion from being added', function () {
    moviesRecommendation(27205, 'Incepcja');
    Http::fake([MOVIES_TMDB.'*' => Http::response([], 500)]);

    Livewire::test('pages::movies.recommendations')
        ->call('add', 'movie-27205', Shelf::ToCheck->value)
        ->assertReturned(fn (array $result): bool => isset($result['id']));
    defer()->invoke();

    expect(MovieTitle::query()->sole())->title->toBe('Incepcja')->isIncomplete()->toBeTrue();
});

test('undoing an add takes the title out of the library and the suggestion returns', function () {
    moviesRecommendation(27205, 'Incepcja');
    moviesFakeIncepcja();

    Livewire::test('pages::movies.recommendations')
        ->call('add', 'movie-27205', Shelf::WatchedMe->value)
        ->call('undo', 'movie-27205')
        ->call('$refresh')
        ->assertSee('TMDB 8,4');

    expect(MovieTitle::query()->count())->toBe(0);
});

test('a refused decision says why and changes nothing', function () {
    moviesRecommendation(27205, 'Incepcja');
    moviesTitle('Incepcja', Shelf::WatchedTogether, ['tmdb_id' => 27205]);
    Http::fake();

    Livewire::test('pages::movies.recommendations')
        ->call('add', 'movie-27205', Shelf::WantMe->value)
        ->assertReturned(fn (array $result): bool => str_contains($result['error'], 'Incepcja'))
        ->call('add', 'movie-27205', 'no_such_shelf')
        ->assertReturned(['error' => 'Tego tytułu nie ma już w rekomendacjach.'])
        ->call('add', 'movie-1', Shelf::WantMe->value)
        ->assertReturned(['error' => 'Tego tytułu nie ma już w rekomendacjach.'])
        ->call('dismiss', 'movie-1')
        ->assertReturned(['error' => 'Tego tytułu nie ma już w rekomendacjach.']);

    expect(MovieTitle::query()->sole()->shelves())->toBe([Shelf::WatchedTogether])
        ->and(MovieDismissal::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('a title added without details gets them when its card or panel opens, and opens without them too', function () {
    $title = moviesTitle('Incepcja', Shelf::WantTogether, ['tmdb_id' => 27205, 'refreshed_at' => null]);
    Http::fake([MOVIES_TMDB.'*' => Http::response([], 500)]);

    $this->get(route('movies.show', $title))->assertOk()->assertSee('Incepcja');
    Livewire::test('movies.drawer')->call('show', 'movie-27205')->assertSee('Chcemy obejrzeć');
    expect($title->fresh()->isIncomplete())->toBeTrue();

    Http::swap(new Factory);
    moviesFakeIncepcja();
    Livewire::test('movies.drawer')->call('show', 'movie-27205')->assertSee(['Reżyseria:', 'Christopher Nolan']);
    expect($title->fresh()->isIncomplete())->toBeFalse();

    $bare = ['media_type' => 'tv', 'tmdb_id' => 1396, 'refreshed_at' => null];
    $series = moviesTitle('Breaking Bad', Shelf::WantMe, $bare);
    Http::fake([MOVIES_TMDB.'tv/1396*' => Http::response(moviesTmdbSeriesDetails())]);
    $this->get(route('movies.show', $series))->assertOk();
    expect($series->fresh()->isIncomplete())->toBeFalse();
});

test('the first visit computes the recommendations once', function () {
    moviesFakeLists(['discover/movie' => [moviesTmdbMovie(70, 'Ojciec chrzestny', ['vote_average' => 8.7])]]);

    Livewire::test('pages::movies.recommendations')->call('firstLoad')->assertSee('Ojciec chrzestny');
    $requests = count(Http::recorded());

    Livewire::test('pages::movies.recommendations')->call('firstLoad');
    expect(Http::recorded())->toHaveCount($requests);
});

test('the refresh command ends quietly without the key', function () {
    config(['movies.tmdb_api_key' => null]);
    Http::fake();
    Mail::fake();
    moviesTitle('Incepcja');

    $this->artisan('movies:refresh')->assertSuccessful()->doesntExpectOutputToContain('Refreshed');

    Http::assertNothingSent();
    Mail::assertNothingSent();
});

test('the refresh command updates titles without details, then pending ones, and rebuilds the lists', function () {
    config(['movies.refresh_per_run' => 3]);
    Mail::fake();
    $watched = moviesTitle('Obejrzany dawno', Shelf::WatchedTogether, ['tmdb_id' => 1, 'refreshed_at' => '2026-01-01']);
    $never = moviesTitle('Nigdy nieodświeżany', Shelf::ToCheck, ['tmdb_id' => 2, 'refreshed_at' => null]);
    $bare = moviesTitle('Obejrzany bez danych', Shelf::WatchedMe, ['tmdb_id' => 5, 'refreshed_at' => null]);
    $older = moviesTitle('Chciany starszy', Shelf::WantMe, ['tmdb_id' => 3, 'refreshed_at' => '2026-06-01']);
    $newer = moviesTitle('Chciany nowszy', Shelf::WantMe, ['tmdb_id' => 4, 'refreshed_at' => '2026-12-01']);
    Http::fake(function (Request $request) {
        if (preg_match('#/3/movie/(\d+)$#', strtok($request->url(), '?'), $match) === 1) {
            return Http::response(moviesTmdbMovieDetails([], (int) $match[1], 'Tytuł '.$match[1]));
        }
        if (str_contains($request->url(), 'omdbapi')) {
            return Http::response(moviesOmdbTitle());
        }

        return Http::response(moviesTmdbPage(
            str_contains($request->url(), 'discover/movie') && (int) $request['page'] === 1
                ? [moviesTmdbMovie(70, 'Ojciec chrzestny')]
                : [],
        ));
    });

    $this->artisan('movies:refresh')
        ->expectsOutputToContain('Refreshed 3 titles.')
        ->expectsOutputToContain('Recommendations rebuilt.')
        ->assertSuccessful();

    expect($never->fresh()->title)->toBe('Tytuł 2')
        ->and($bare->fresh()->title)->toBe('Tytuł 5')
        ->and($older->fresh()->title)->toBe('Tytuł 3')
        ->and($older->fresh()->ratings)->toMatchArray(['imdb' => 8.8])
        ->and($newer->fresh()->title)->toBe('Chciany nowszy')
        ->and($watched->fresh()->title)->toBe('Obejrzany dawno')
        ->and(MovieRecommendation::query()->pluck('title')->all())->toBe(['Ojciec chrzestny']);
    Mail::assertNothingSent();
});

test('a waiting title that appears on a subscribed service is e-mailed once and shown on the library', function () {
    Mail::fake();
    moviesService(MOVIES_NETFLIX, 'Netflix');
    moviesService(MOVIES_HBO, 'HBO Max', subscribed: false);
    $wanted = moviesTitle('Incepcja', Shelf::WantPartner, ['tmdb_id' => 27205]);
    $watched = moviesTitle('Obejrzany', Shelf::WatchedTogether, ['tmdb_id' => 7]);
    $flatrate = [moviesTmdbProvider(MOVIES_NETFLIX, 'Netflix'), moviesTmdbProvider(MOVIES_HBO, 'HBO Max')];
    $fake = fn (array $services) => Http::fake(fn (Request $request) => Http::response(match (true) {
        preg_match('#/3/movie/(27205|7)$#', strtok($request->url(), '?'), $match) === 1 => moviesTmdbMovieDetails(
            $services,
            (int) $match[1],
            $match[1] === '7' ? 'Obejrzany' : 'Incepcja',
        ),
        str_contains($request->url(), 'omdbapi') => moviesOmdbTitle(),
        default => moviesTmdbPage([]),
    }));

    $fake($flatrate);
    $this->artisan('movies:refresh')->expectsOutputToContain('Sent the e-mail about 1 new')->assertSuccessful();

    Mail::assertSent(NewOnSubscriptions::class, function (NewOnSubscriptions $mail) use ($wanted): bool {
        $html = $mail->render();

        return $mail->hasTo('owner@example.test')
            && $mail->titles() === [[
                'title' => 'Incepcja',
                'year' => 2010,
                'services' => ['Netflix'],
                'url' => route('movies.show', $wanted),
            ]]
            && str_contains($html, 'Nowe w Waszych abonamentach')
            && str_contains($html, 'Incepcja')
            && ! str_contains($html, 'Obejrzany');
    });
    expect(MovieAvailability::query()->count())->toBe(2)
        ->and(MovieAvailability::query()->whereNotNull('announced_at')->sole()->movie_title_id)->toBe($wanted->id);

    $this->artisan('movies:refresh')->assertSuccessful();
    Mail::assertSentCount(1);

    Livewire::test('pages::movies.index')
        ->assertSeeInOrder(['Nowe w Waszych abonamentach', 'Incepcja', 'Netflix'])
        ->call('dismissNews')
        ->assertDontSee('Nowe w Waszych abonamentach');
    expect(app(SubscriptionWatch::class)->news())->toBeEmpty();

    Http::swap(new Factory);
    Http::preventStrayRequests();
    $fake([]);
    $this->artisan('movies:refresh')->assertSuccessful();
    expect(MovieAvailability::query()->count())->toBe(0);
    Mail::assertSentCount(1);

    Http::swap(new Factory);
    Http::preventStrayRequests();
    $fake($flatrate);
    $this->artisan('movies:refresh')->assertSuccessful();
    Mail::assertSentCount(2);
    expect($watched->fresh()->isPending())->toBeFalse();
});

test('no e-mail goes out without a recipient but the library still shows the news', function () {
    config(['movies.mail_to' => null]);
    Mail::fake();
    moviesService(MOVIES_NETFLIX, 'Netflix');
    moviesTitle('Incepcja', Shelf::ToCheck, ['providers' => moviesProviders([MOVIES_NETFLIX => 'Netflix'])]);

    $news = app(SubscriptionWatch::class)->record(announce: true);

    expect($news)->toHaveCount(1)
        ->and(app(SubscriptionWatch::class)->notify($news))->toBeFalse()
        ->and(app(SubscriptionWatch::class)->news())->toHaveCount(1);
    Mail::assertNothingSent();
});

test('a suggestion opens in the details panel with data fetched once from the film database', function () {
    moviesService(MOVIES_HBO, 'HBO Max');
    moviesRecommendation(27205, 'Incepcja', attributes: ['seeds' => ['watched' => ['Tenet']]]);
    moviesFakeIncepcja();

    $this->get(route('movies.recommendations'))->assertOk()
        ->assertSee('movie-drawer-open')
        ->assertSee('film=movie-27205');

    $panel = Livewire::test('movies.drawer', ['recommending' => true])
        ->call('show', 'movie-27205')
        ->assertSet('error', null)
        ->assertSee(['Incepcja', 'Inception', '15 lipca 2010', 'Film', '2 godz. 28 min', 'Akcja, Sci-Fi'])
        ->assertSee(['Reżyseria:', 'Christopher Nolan', 'Obsada:', 'Leonardo DiCaprio', 'Opis filmu Incepcja.'])
        ->assertSee(['TMDB', '8,4', 'IMDb', '8,8', 'Rotten Tomatoes', '86%', 'Metacritic', '74'])
        ->assertSee(['Gdzie obejrzeć', 'Netflix', 'HBO Max', 'W Waszym abonamencie:', 'bo oglądaliście: Tenet'])
        ->assertSee('https://www.youtube.com/watch?v=official-en')
        ->assertSee(['Chcę', 'Widziane', 'Razem', 'Do sprawdzenia', 'Odrzuć'])
        ->assertSeeHtml('data-ref="movie-27205"')
        ->assertSeeHtml("mark(\$el, 'watched_together'); close()")
        ->assertSeeHtml('skip($el); close()')
        ->assertDontSee('Nasze oceny');
    $requests = count(Http::recorded());
    expect($requests)->toBe(2)->and(MovieTitle::query()->count())->toBe(0);

    $panel->call('show', 'movie-27205')->assertSee('Christopher Nolan');
    Livewire::test('movies.drawer')->call('show', 'movie-27205')
        ->assertSee('Christopher Nolan')
        ->assertDontSee('Odrzuć');
    expect(Http::recorded())->toHaveCount($requests);
});

test('the details panel says so when the film database fails', function () {
    moviesRecommendation(27205, 'Incepcja');
    Http::fake([MOVIES_TMDB.'*' => Http::response([], 500)]);

    Livewire::test('movies.drawer', ['recommending' => true])
        ->call('show', 'movie-27205')
        ->assertOk()
        ->assertSee(['Nie udało się pobrać szczegółów', 'Baza filmów (TMDB) odrzuciła zapytanie (kod 500).'])
        ->call('show', 'bzdura')
        ->assertOk();
});
