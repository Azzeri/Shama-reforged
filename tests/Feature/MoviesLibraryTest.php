<?php

use App\Models\MovieAvailability;
use App\Models\MovieService;
use App\Models\MovieTitle;
use App\Models\User;
use App\Movies\Library;
use App\Movies\MediaType;
use App\Movies\RatingSource;
use App\Movies\Shelf;
use App\Movies\TitleAlreadyInLibrary;
use App\Movies\Viewer;
use App\Movies\ViewerState;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

require_once __DIR__.'/../Fixtures/movies.php';

/**
 * Tests for the films and series library: access, adding from the film database, the two
 * viewers' states and ratings, the card and the subscriptions.
 *
 * @author Mariusz Waloszczyk
 */
beforeEach(function () {
    app()->setLocale('pl');
    moviesWithKeys();
    Http::preventStrayRequests();
    $this->actingAs(User::factory()->create(['modules' => ['entertainment']]));
});

dataset('films screens', [
    'library' => ['movies.index'],
    'add title' => ['movies.create'],
    'recommendations' => ['movies.recommendations'],
    'subscriptions' => ['movies.services'],
]);

test('a films screen opens for a user with the entertainment module', function (string $route) {
    $this->get(route($route))->assertOk()->assertSee('TMDB');
})->with('films screens');

test('a films screen sends a user without the module to the start screen', function (string $route) {
    $this->actingAs(User::factory()->create(['modules' => ['meals']]))
        ->get(route($route))
        ->assertRedirect(route('home'));
})->with('films screens');

test('the card is refused without the module and the menu leads to the films', function () {
    $title = moviesTitle('Incepcja');

    $this->get(route('movies.show', $title))->assertOk()->assertSee('Incepcja');
    $this->get(route('games.index'))->assertSee(route('movies.index'))->assertSee('Filmy i seriale');
    $this->get(route('entertainment.more'))->assertSee(route('movies.index'));

    $this->actingAs(User::factory()->create(['modules' => ['meals']]))
        ->get(route('movies.show', $title))
        ->assertRedirect(route('home'));
});

test('searching lists films and series and adding one fills it from the film database', function () {
    Http::fake([
        MOVIES_TMDB.'search/multi*' => Http::response(moviesTmdbPage([
            moviesTmdbMovie(27205, 'Incepcja', ['media_type' => 'movie']),
            moviesTmdbSeries(1396, 'Breaking Bad', ['media_type' => 'tv']),
        ])),
        MOVIES_TMDB.'movie/27205*' => Http::response(moviesTmdbMovieDetails()),
        MOVIES_OMDB => Http::response(moviesOmdbTitle()),
    ]);

    Livewire::test('pages::movies.create')
        ->set('query', 'incepcja')
        ->assertSee('Incepcja')
        ->assertSee('Breaking Bad')
        ->assertSee('Serial')
        ->set('shelf', Shelf::WatchedTogether->value)
        ->call('add', 'movie', 27205)
        ->assertSet('error', null)
        ->assertSee('Dodano „Incepcja”.')
        ->assertSee('W bibliotece – otwórz');

    $title = MovieTitle::query()->sole();
    expect($title->media_type)->toBe(MediaType::Movie)
        ->and($title->imdb_id)->toBe('tt1375666')
        ->and($title->original_title)->toBe('Inception')
        ->and($title->release_date->toDateString())->toBe('2010-07-15')
        ->and($title->genres)->toBe(['Akcja', 'Sci-Fi'])
        ->and($title->runtime)->toBe(148)
        ->and($title->trailer_key)->toBe('official-en')
        ->and($title->directors)->toBe(['Christopher Nolan'])
        ->and($title->cast)->toHaveCount(5)->toContain('Leonardo DiCaprio')
        ->and($title->ratings)->toBe(['tmdb' => 8.4, 'imdb' => 8.8, 'rotten_tomatoes' => 86, 'metacritic' => 74])
        ->and(array_column($title->providers['flatrate'], 'name'))->toBe(['Netflix', 'HBO Max'])
        ->and($title->shelves())->toBe([Shelf::WatchedTogether])
        ->and($title->watched_on)->toBeNull()
        ->and($title->refreshed_at)->not->toBeNull();
});

test('a title cannot be added twice', function () {
    moviesFakeIncepcja();
    app(Library::class)->add(MediaType::Movie, 27205, Shelf::ToCheck);

    expect(fn () => app(Library::class)->add(MediaType::Movie, 27205, Shelf::WantMe))
        ->toThrow(TitleAlreadyInLibrary::class);

    Livewire::test('pages::movies.create')
        ->call('add', 'movie', 27205)
        ->assertSet('added', null)
        ->assertSee('„Incepcja” jest już w bibliotece.');

    expect(MovieTitle::query()->count())->toBe(1);
});

test('without OMDb only the TMDB rating is kept and earlier ratings survive a failed refresh', function () {
    config(['movies.omdb_api_key' => null]);
    Http::fake([MOVIES_TMDB.'movie/27205*' => Http::response(moviesTmdbMovieDetails())]);
    $title = app(Library::class)->add(MediaType::Movie, 27205, Shelf::ToCheck);
    expect($title->ratings)->toBe(['tmdb' => 8.4]);

    $title->update(['ratings' => ['tmdb' => 8.0, 'imdb' => 8.8]]);
    app(Library::class)->refresh($title);
    expect($title->fresh()->ratings)->toBe(['tmdb' => 8.4, 'imdb' => 8.8]);
});

test('the search and the add screen show a notice when the film database key is missing', function () {
    config(['movies.tmdb_api_key' => null]);
    Http::fake();

    $this->get(route('movies.create'))->assertOk()
        ->assertSee('Baza filmów nie jest podłączona')
        ->assertSee('TMDB_API_KEY');
    $this->get(route('movies.recommendations'))->assertOk()->assertSee('Baza filmów nie jest podłączona');
    $this->get(route('movies.services'))->assertOk()->assertSee('Baza filmów nie jest podłączona');
    Livewire::test('pages::movies.create')->assertDontSee('Znajdź film albo serial');
    Http::assertNothingSent();
});

test('a film database failure during the search shows a readable message', function () {
    Http::fake([MOVIES_TMDB.'*' => Http::response([], 503)]);

    Livewire::test('pages::movies.create')
        ->set('query', 'incepcja')
        ->assertOk()
        ->assertSee('Baza filmów (TMDB) odrzuciła zapytanie (kod 503).');
});

test('shelves follow the two viewers and a mixed title stands on two of them', function (
    ?ViewerState $me,
    ?ViewerState $partner,
    array $shelves,
) {
    expect(Shelf::of($me, $partner))->toBe($shelves);
})->with([
    'nobody decided' => [null, null, [Shelf::ToCheck]],
    'both watched' => [ViewerState::Watched, ViewerState::Watched, [Shelf::WatchedTogether]],
    'both want' => [ViewerState::Wants, ViewerState::Wants, [Shelf::WantTogether]],
    'only I watched' => [ViewerState::Watched, null, [Shelf::WatchedMe]],
    'only the partner wants' => [null, ViewerState::Wants, [Shelf::WantPartner]],
    'I watched, the partner wants' => [
        ViewerState::Watched, ViewerState::Wants, [Shelf::WatchedMe, Shelf::WantPartner],
    ],
    'I want, the partner watched' => [ViewerState::Wants, ViewerState::Watched, [Shelf::WatchedPartner, Shelf::WantMe]],
]);

test('the library has a tab per shelf with counts and a mixed title shows under both', function () {
    moviesTitle('Razem obejrzany', Shelf::WatchedTogether);
    moviesTitle('Do sprawdzenia tytuł', Shelf::ToCheck);
    moviesTitle('Mieszany tytuł', Shelf::WatchedMe)->update(['state_partner' => ViewerState::Wants]);

    Livewire::test('pages::movies.index')
        ->assertSee(['Razem obejrzany', 'Do sprawdzenia tytuł', 'Mieszany tytuł'])
        ->assertSee(['Obejrzane — Mariusz', 'Chce — Natalia', 'Chcemy obejrzeć', 'Obejrzane razem'])
        ->assertSet('counts', fn (array $counts): bool => $counts[Shelf::WatchedMe->value] === 1
            && $counts[Shelf::WantPartner->value] === 1
            && $counts[Shelf::WatchedTogether->value] === 1
            && $counts[Shelf::WantTogether->value] === 0)
        ->set('shelf', Shelf::WantPartner->value)
        ->assertSee('Mieszany tytuł')
        ->assertDontSee('Razem obejrzany')
        ->set('shelf', Shelf::WatchedMe->value)
        ->assertSee('Mieszany tytuł')
        ->assertDontSee('Do sprawdzenia tytuł')
        ->set('shelf', Shelf::WantTogether->value)
        ->assertSee('Brak tytułów w tym widoku');
});

test('the library filters by type and text and sorts', function () {
    moviesTitle('Alfa film', Shelf::ToCheck, ['ratings' => ['tmdb' => 6.1], 'release_date' => '1999-01-01']);
    moviesTitle('Beta serial', Shelf::ToCheck, ['media_type' => MediaType::Series, 'ratings' => ['tmdb' => 9.1]]);
    moviesTitle('Żółta łódź', Shelf::WatchedTogether, ['rating_me' => 9, 'rating_partner' => 7]);

    Livewire::test('pages::movies.index')
        ->set('type', MediaType::Series->value)
        ->assertSee('Beta serial')
        ->assertDontSee('Alfa film')
        ->set('type', '')
        ->set('search', 'zolta lodz')
        ->assertSee('Żółta łódź')
        ->assertDontSee('Beta serial')
        ->set('search', '')
        ->set('sort', 'external')
        ->assertSeeInOrder(['Beta serial', 'Alfa film', 'Mariusz 9'])
        ->set('sort', 'own')
        ->assertSeeInOrder(['Mariusz 9', 'Natalia 7', 'Alfa film'])
        ->set('sort', 'title')
        ->assertSeeInOrder(['Alfa film', 'Beta serial', 'Mariusz 9'])
        ->set('sort', 'year')
        ->assertSeeInOrder(['Mariusz 9', 'Alfa film']);
});

test('a preset sets both viewers at once and each viewer can be set alone', function () {
    $title = moviesTitle('Incepcja', Shelf::ToCheck);

    $card = Livewire::test('pages::movies.show', ['movie' => $title])
        ->assertSee('Do sprawdzenia')
        ->call('preset', Shelf::WantTogether->value);
    expect($title->fresh()->shelves())->toBe([Shelf::WantTogether])
        ->and($title->fresh()->watched_on)->toBeNull();

    $card->call('setState', Viewer::Me->value, ViewerState::Watched->value);
    expect($title->fresh()->shelves())->toBe([Shelf::WatchedMe, Shelf::WantPartner])
        ->and($title->fresh()->watched_on->toDateString())->toBe(now()->toDateString());

    $card->call('setState', Viewer::Me->value, '')->call('setState', Viewer::Partner->value, '');
    expect($title->fresh()->shelves())->toBe([Shelf::ToCheck]);

    $card->call('setState', Viewer::Partner->value, ViewerState::Wants->value);
    expect($title->fresh()->shelves())->toBe([Shelf::WantPartner]);

    $card->call('preset', Shelf::WatchedTogether->value);
    expect($title->fresh()->state_me)->toBe(ViewerState::Watched)
        ->and($title->fresh()->state_partner)->toBe(ViewerState::Watched);
});

test('each viewer rates from 1 to 10, the same number again clears the rating', function () {
    $title = moviesTitle('Incepcja', Shelf::WatchedTogether);

    $card = Livewire::test('pages::movies.show', ['movie' => $title])
        ->call('rate', Viewer::Me->value, 8)
        ->call('rate', Viewer::Partner->value, 10)
        ->assertHasNoErrors()
        ->assertSee('8 / 10');
    expect($title->fresh()->rating_me)->toBe(8)->and($title->fresh()->rating_partner)->toBe(10);

    $card->call('rate', Viewer::Me->value, 8);
    expect($title->fresh()->rating_me)->toBeNull()->and($title->fresh()->rating_partner)->toBe(10);
});

test('a rating outside 1–10 is refused', function (int $score) {
    $title = moviesTitle('Incepcja', Shelf::WatchedTogether, ['rating_me' => 6]);

    Livewire::test('pages::movies.show', ['movie' => $title])
        ->call('rate', Viewer::Me->value, $score)
        ->assertHasErrors('rating')
        ->assertSee('Ocena to liczba całkowita od 1 do 10.');

    expect($title->fresh()->rating_me)->toBe(6);
})->with([0, 11, -3]);

test('the card shows outside ratings, where to watch, the trailer and saves the day and notes', function () {
    moviesService(MOVIES_NETFLIX, 'Netflix');
    $title = moviesTitle('Incepcja', Shelf::WantTogether, [
        'ratings' => ['tmdb' => 8.4, 'imdb' => 8.8, 'rotten_tomatoes' => 86],
        'providers' => ['rent' => [['id' => 2, 'name' => 'Apple TV Store', 'logo' => null]]]
            + moviesProviders([MOVIES_NETFLIX => 'Netflix', MOVIES_HBO => 'HBO Max']),
        'trailer_key' => 'YoHD9XEInc0',
        'overview' => 'Złodziej snów.',
        'runtime' => 148,
    ]);

    Livewire::test('pages::movies.show', ['movie' => $title])
        ->assertSeeInOrder(['TMDB', '8,4', 'IMDb', '8,8', 'Rotten Tomatoes', '86%'])
        ->assertDontSee('Metacritic')
        ->assertSee(['Gdzie obejrzeć', 'W abonamencie', 'Netflix', 'HBO Max', 'Wypożyczenie', 'Apple TV Store'])
        ->assertSee('W Waszym abonamencie:')
        ->assertSee(['Dane: JustWatch', 'locale=PL', 'Złodziej snów.', '2 godz. 28 min'])
        ->assertSee('https://www.youtube.com/watch?v=YoHD9XEInc0')
        ->set('watchedOn', '2026-12-20')
        ->set('notes', 'Obejrzeć jeszcze raz.')
        ->assertHasNoErrors();

    expect($title->fresh()->watched_on->toDateString())->toBe('2026-12-20')
        ->and($title->fresh()->notes)->toBe('Obejrzeć jeszcze raz.');
});

test('a title without a known trailer links to a YouTube search', function () {
    $title = moviesTitle('Żółta łódź', Shelf::ToCheck);

    expect($title->trailerUrl())
        ->toBe('https://www.youtube.com/results?search_query='.rawurlencode('Żółta łódź 2010 zwiastun'));
    Livewire::test('pages::movies.show', ['movie' => $title])->assertSeeHtml('search_query=%C5%BB%C3%B3%C5%82ta');
});

test('the card refreshes the data from the film database and deletes the title', function () {
    moviesFakeIncepcja();
    $title = moviesTitle('Stary tytuł', Shelf::WantMe, ['tmdb_id' => 27205, 'rating_me' => 7]);

    $card = Livewire::test('pages::movies.show', ['movie' => $title])
        ->call('refreshData')
        ->assertSet('error', null)
        ->assertSee(['Odświeżono.', 'Incepcja']);
    expect($title->fresh()->title)->toBe('Incepcja')
        ->and($title->fresh()->externalRating(RatingSource::Imdb))->toBe(8.8)
        ->and($title->fresh()->rating_me)->toBe(7)
        ->and($title->fresh()->shelves())->toBe([Shelf::WantMe]);

    $card->call('delete')->assertRedirect(route('movies.index'));
    expect(MovieTitle::query()->count())->toBe(0);
});

test('the subscriptions screen reads the services once and ticks them', function () {
    Http::fake([
        MOVIES_TMDB.'watch/providers/movie*' => Http::response(['results' => [
            moviesTmdbProvider(MOVIES_NETFLIX, 'Netflix'), moviesTmdbProvider(MOVIES_HBO, 'HBO Max', 4),
        ]]),
        MOVIES_TMDB.'watch/providers/tv*' => Http::response([
            'results' => [moviesTmdbProvider(MOVIES_NETFLIX, 'Netflix')],
        ]),
    ]);

    $page = Livewire::test('pages::movies.services')
        ->call('firstLoad')
        ->assertSee(['Netflix', 'HBO Max', 'Nie zaznaczono jeszcze żadnego serwisu.'])
        ->call('toggle', MOVIES_HBO)
        ->assertSee('Zaznaczone:');
    expect(MovieService::subscribedIds())->toBe([MOVIES_HBO]);

    $page->call('firstLoad')->call('toggle', MOVIES_HBO);
    expect(MovieService::subscribedIds())->toBe([])->and(MovieService::query()->count())->toBe(2);
    Http::assertSentCount(2);
});

test('titles on a subscribed service are marked and can be the only ones shown', function () {
    moviesService(MOVIES_NETFLIX, 'Netflix');
    moviesService(MOVIES_HBO, 'HBO Max', subscribed: false);
    moviesTitle('Na Netfliksie', Shelf::WantTogether, ['providers' => moviesProviders([MOVIES_NETFLIX => 'Netflix'])]);
    moviesTitle('Tylko HBO', Shelf::WantTogether, ['providers' => moviesProviders([MOVIES_HBO => 'HBO Max'])]);

    Livewire::test('pages::movies.index')
        ->assertSee(['Na Netfliksie', 'Tylko HBO', 'W abonamencie'])
        ->set('subscribedOnly', true)
        ->assertSee('Na Netfliksie')
        ->assertDontSee('Tylko HBO');
});

test('a title already on a subscribed service when added or when the service is ticked is not news', function () {
    moviesService(MOVIES_NETFLIX, 'Netflix');
    moviesService(MOVIES_HBO, 'HBO Max', subscribed: false);
    moviesFakeIncepcja();

    app(Library::class)->add(MediaType::Movie, 27205, Shelf::WantTogether);
    expect(MovieAvailability::query()->pluck('announced_at', 'provider_id')->all())->toBe([MOVIES_NETFLIX => null]);

    Livewire::test('pages::movies.services')->call('toggle', MOVIES_HBO);
    expect(MovieAvailability::query()->whereNull('announced_at')->count())->toBe(2);

    Livewire::test('pages::movies.index')->assertDontSee('Nowe w Waszych abonamentach');
});

test('the card names the director and the cast of a film and the creators of a series', function () {
    $film = moviesTitle('Incepcja', Shelf::ToCheck, [
        'directors' => ['Christopher Nolan'],
        'cast' => ['Leonardo DiCaprio', 'Tom Hardy'],
    ]);
    $series = moviesTitle('Breaking Bad', Shelf::ToCheck, [
        'media_type' => MediaType::Series,
        'directors' => ['Vince Gilligan'],
    ]);

    $this->get(route('movies.show', $film))
        ->assertSeeInOrder(['Reżyseria:', 'Christopher Nolan', 'Obsada:', 'Leonardo DiCaprio, Tom Hardy']);
    $this->get(route('movies.show', $series))
        ->assertSeeInOrder(['Twórcy:', 'Vince Gilligan'])
        ->assertDontSee('Reżyseria:')
        ->assertDontSee('Obsada:');
});

test('a refresh fills the director and the cast of a title added before they were kept', function () {
    moviesFakeIncepcja();
    $title = moviesTitle('Incepcja', Shelf::WatchedTogether, ['tmdb_id' => 27205]);
    expect($title->directors)->toBeNull();

    app(Library::class)->refresh($title);

    expect($title->fresh()->directors)->toBe(['Christopher Nolan'])
        ->and($title->fresh()->cast[0])->toBe('Leonardo DiCaprio');
});

test('the library opens a title in the details panel without asking the film database', function () {
    Http::fake();
    moviesService(MOVIES_NETFLIX, 'Netflix');
    $title = moviesTitle('Incepcja', Shelf::WantTogether, [
        'tmdb_id' => 27205,
        'directors' => ['Christopher Nolan'],
        'cast' => ['Leonardo DiCaprio'],
        'ratings' => ['tmdb' => 8.4, 'imdb' => 8.8],
        'providers' => moviesProviders([MOVIES_NETFLIX => 'Netflix']),
        'trailer_key' => 'YoHD9XEInc0',
        'overview' => 'Złodziej snów.',
    ]);

    $this->get(route('movies.index'))->assertOk()->assertSee('movie-drawer-open')->assertSee('movie-27205');

    Livewire::test('movies.drawer')
        ->call('show', 'movie-27205')
        ->assertSee(['Incepcja', 'Chcemy obejrzeć', 'Reżyseria:', 'Christopher Nolan'])
        ->assertSee(['Obsada:', 'Leonardo DiCaprio'])
        ->assertSee(['W Waszym abonamencie:', 'Netflix', 'IMDb', '8,8', 'Złodziej snów.', 'Gdzie obejrzeć'])
        ->assertSee('https://www.youtube.com/watch?v=YoHD9XEInc0')
        ->assertSee(route('movies.show', $title))
        ->assertDontSee('Odrzuć');
    Http::assertNothingSent();
});

test('status and ratings change in the details panel and the library hears about it', function () {
    Http::fake();
    $title = moviesTitle('Incepcja', Shelf::WantTogether, ['tmdb_id' => 27205]);

    Livewire::test('movies.drawer')
        ->call('show', 'movie-27205')
        ->call('preset', Shelf::WatchedTogether->value)
        ->assertDispatched('movies-changed')
        ->assertSee('Obejrzane razem')
        ->call('setState', Viewer::Partner->value, ViewerState::Wants->value)
        ->call('rate', Viewer::Me->value, 9)
        ->assertSee('9 / 10')
        ->call('rate', Viewer::Partner->value, 11)
        ->assertHasErrors('rating');

    expect($title->fresh()->shelves())->toBe([Shelf::WatchedMe, Shelf::WantPartner])
        ->and($title->fresh()->rating_me)->toBe(9)
        ->and($title->fresh()->rating_partner)->toBeNull()
        ->and($title->fresh()->watched_on?->toDateString())->toBe(now()->toDateString());

    Livewire::test('pages::movies.index')
        ->assertSee('Mariusz 9')
        ->dispatch('movies-changed')
        ->assertOk();
});
