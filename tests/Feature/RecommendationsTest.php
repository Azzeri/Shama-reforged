<?php

use App\Dashboard\Game\Status;
use App\Dashboard\Recommend\Recommendations;
use App\Dashboard\Screens\RecommendedGame;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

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

test('a dismissed game leaves the list and can be restored', function () {
    recommendationRow(1, 'The Witcher 3');

    $page = Livewire::test('pages::recommendations.index')
        ->call('dismiss', 1)
        ->assertSee(__(
            'Dismissed ":title" – it will not come back in the recommendations.',
            ['title' => 'The Witcher 3'],
        ))
        ->assertDontSee('CD Projekt RED');

    expect(DB::table('recommendation_dismissed')->where('igdb_id', 1)->value('title'))->toBe('The Witcher 3');

    $page->call('restore', 1)
        ->assertSet('last', null)
        ->assertSee('CD Projekt RED');

    expect(DB::table('recommendation_dismissed')->count())->toBe(0);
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

test('adding a game shows a readable error when the game database is not available', function () {
    recommendationRow(1, 'The Witcher 3');

    Livewire::test('pages::recommendations.index')
        ->call('add', 1)
        ->assertOk()
        ->assertSet('last', null)
        ->assertSee('IGDB');

    expect(DB::table('games')->count())->toBe(0);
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
