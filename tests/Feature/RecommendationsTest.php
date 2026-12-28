<?php

use App\Dashboard\Dashboard;
use App\Dashboard\Game\Status;
use App\Dashboard\Recommend\Recommendations;
use App\Dashboard\Screens\RecommendedGame;
use App\Models\User;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Illuminate\Support\defer;

/**
 * @param  array<string, mixed>  $data
 */
function recommendationRow(
    int $igdbId,
    string $title,
    string $section = Recommendations::CLASSICS,
    array $data = [],
): void {
    DB::table('recommendations')->insert([
        'igdb_id' => $igdbId,
        'section' => $section,
        'score' => 100 - $igdbId,
        'reason' => 'lubisz: RPG',
        'data' => json_encode($data + [
            'igdbId' => $igdbId,
            'title' => $title,
            'releaseDate' => '2015-05-19',
            'upcoming' => false,
            'genres' => ['RPG'],
            'cover' => "https://images.example.test/{$igdbId}.jpg",
            'rating' => 92,
            'ratingCount' => 500,
            'hypes' => 0,
            'developer' => 'CD Projekt RED',
            'summary' => 'A story-driven open world RPG.',
            'screenshots' => [
                ['thumb' => 'https://images.example.test/t.jpg', 'full' => 'https://images.example.test/f.jpg'],
            ],
            'trailer' => 'abc123',
        ]),
        'computed_at' => '2026-12-27T14:51:00+01:00',
    ]);
}

beforeEach(function () {
    config(['dashboard.igdb_client_id' => null, 'dashboard.igdb_client_secret' => null]);
    $this->actingAs(User::factory()->create(['modules' => ['meals', 'entertainment', 'finance']]));
});

test('the recommendations page lists the sections with remote covers', function () {
    recommendationRow(1, 'The Witcher 3');
    recommendationRow(2, 'Fresh Game', Recommendations::NEW);

    $this->get(route('recommendations.index'))
        ->assertOk()
        ->assertSeeInOrder([
            __('Classics'),
            'The Witcher 3',
            'CD Projekt RED',
            'lubisz: RPG',
            __('New releases'),
            'Fresh Game',
        ])
        ->assertSee('https://images.example.test/1.jpg')
        ->assertSee('14:51');
});

test('a user without the entertainment module cannot open the recommendations', function () {
    $this->actingAs(User::factory()->create(['modules' => ['meals']]))
        ->get(route('recommendations.index'))
        ->assertRedirect(route('home'));
});

test('a section shows twelve games until more are asked for', function () {
    foreach (range(1, 14) as $id) {
        recommendationRow($id, "Classic number {$id}.");
    }

    Livewire::test('pages::recommendations.index')
        ->assertSee('Classic number 12.')
        ->assertDontSee('Classic number 13.')
        ->call('more', Recommendations::CLASSICS)
        ->assertSee('Classic number 14.');
});

test('a dismissed game leaves the list without the page being drawn again and can be restored', function () {
    recommendationRow(1, 'The Witcher 3');

    $page = Livewire::test('pages::recommendations.index')->call('dismiss', 1)->assertReturned([]);

    expect($page->effects)->not->toHaveKey('html')
        ->and(DB::table('recommendation_dismissed')->where('igdb_id', 1)->value('title'))->toBe('The Witcher 3');
    $page->call('$refresh')->assertDontSee('CD Projekt RED');

    $page->call('restore', 1)->assertSee('CD Projekt RED');
    expect(DB::table('recommendation_dismissed')->count())->toBe(0);
});

test('the last dismissal is undone and the game returns', function () {
    recommendationRow(1, 'The Witcher 3');

    Livewire::test('pages::recommendations.index')
        ->call('dismiss', 1)
        ->call('undo', 1)
        ->call('$refresh')
        ->assertSee('CD Projekt RED');

    expect(DB::table('recommendation_dismissed')->count())->toBe(0);
});

test('the card offers both decisions as labelled one-tap buttons', function () {
    recommendationRow(1, 'The Witcher 3');

    $this->get(route('recommendations.index'))
        ->assertOk()
        ->assertSeeInOrder([
            'data-rec="1"', 'data-ref="1"', 'mark($el)', 'aria-label="'.__('To check').': The Witcher 3"',
            'skip($el)', 'aria-label="'.__('Dismiss').': The Witcher 3"',
        ], false);
});

test('the details show the gallery, the trailer and the description', function () {
    recommendationRow(1, 'The Witcher 3');

    Livewire::test('pages::recommendations.index')
        ->call('open', 1)
        ->assertSet('detailsId', 1)
        ->assertSee('youtube-nocookie.com/embed/abc123')
        ->assertSee(__('Trailer'))
        ->call('closeDetails')
        ->assertDontSee('youtube-nocookie.com/embed/abc123');
});

test('one tap adds a game from its recommendation without the game database and without drawing', function () {
    recommendationRow(1942, 'The Witcher 3', data: ['genres' => ['RPG', 'Akcja']]);
    $this->swap(DeferredCallbackCollection::class, new DeferredCallbackCollection);

    $page = Livewire::test('pages::recommendations.index')->call('add', 1942);

    $game = DB::table('games')->sole();
    $page->assertReturned(['id' => $game->id]);
    expect($page->effects)->not->toHaveKey('html')
        ->and($game)
        ->title->toBe('The Witcher 3')
        ->status->toBe(Status::ToCheck->value)
        ->igdb_id->toBe(1942)
        ->developer->toBe('CD Projekt RED')
        ->release_date->toBe('2015-05-19')
        ->api_snapshot->toBeNull()
        ->and(Dashboard::games()->get($game->id)['genres'])->toEqualCanonicalizing(['RPG', 'Akcja'])
        ->and(count(defer()))->toBe(1);
    $page->call('$refresh')->assertDontSee('CD Projekt RED');
});

test('a game database that does not answer leaves the added game waiting for its data', function () {
    recommendationRow(1, 'The Witcher 3');

    Livewire::test('pages::recommendations.index')->call('add', 1);
    $gameId = (int) DB::table('games')->value('id');

    expect(RecommendedGame::complete($gameId))->toBeFalse()
        ->and(RecommendedGame::completePending())->toBe(0)
        ->and(DB::table('games')->where('id', $gameId)->value('api_snapshot'))->toBeNull();
    $this->get(route('games.show', $gameId))->assertOk()->assertSee('The Witcher 3');
});

test('a game that has its game database data is not asked about again', function () {
    recommendationRow(1, 'The Witcher 3');
    $gameId = RecommendedGame::addSuggested(Dashboard::recommendations()->find(1));
    DB::table('games')->where('id', $gameId)->update(['api_snapshot' => '{"igdbId":1}']);

    expect(RecommendedGame::complete($gameId))->toBeTrue()->and(RecommendedGame::completePending())->toBe(0);
});

test('undoing an add takes the game out of the library as long as it is only to check', function () {
    recommendationRow(1, 'The Witcher 3');
    recommendationRow(2, 'Gothic');
    $page = Livewire::test('pages::recommendations.index')->call('add', 1)->call('add', 2);
    DB::table('games')->where('igdb_id', 2)->update(['status' => Status::ToBuy->value]);

    $page->call('undo', 1)->call('undo', 2)->call('$refresh')->assertSee('The Witcher 3')->assertDontSee('Gothic');

    expect(DB::table('games')->pluck('igdb_id')->all())->toBe([2]);
});

test('a refused decision says why and changes nothing', function () {
    recommendationRow(1, 'The Witcher 3');
    $missing = ['error' => __('This game is no longer among the recommendations.')];

    Livewire::test('pages::recommendations.index')
        ->call('add', 1)
        ->call('add', 1)
        ->assertReturned(['error' => __('“:title” is already in the library.', ['title' => 'The Witcher 3'])])
        ->call('add', 7)
        ->assertReturned($missing)
        ->call('dismiss', 7)
        ->assertReturned($missing);

    expect(DB::table('games')->count())->toBe(1)->and(DB::table('recommendation_dismissed')->count())->toBe(0);
});

test('a recommended game goes to the library as a game to check, linked with the game database', function () {
    $details = [
        'igdbId' => 1942,
        'title' => 'The Witcher 3',
        'developer' => 'CD Projekt RED',
        'publisher' => null,
        'country' => 'Polska',
        'releaseDate' => '2015-05-19',
        'genres' => ['RPG'],
        'coverSource' => 'https://images.example.test/cover.jpg',
        'heroSource' => null,
        'steamAppId' => '292030',
    ];

    expect(RecommendedGame::input($details))->toMatchArray([
        'title' => 'The Witcher 3',
        'status' => Status::ToCheck->value,
        'igdbId' => 1942,
        'publisher' => '',
        'steamAppId' => '292030',
        'coverSource' => 'https://images.example.test/cover.jpg',
        'igdbSnapshot' => $details,
    ]);
});
