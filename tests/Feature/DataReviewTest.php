<?php

use App\Dashboard\Game\Status;
use App\Dashboard\Screens\ChangeField;
use App\Dashboard\Screens\DataField;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * A game with complete data unless the given columns say otherwise.
 *
 * @param  array<string, mixed>  $columns
 */
function reviewGame(string $title, array $columns = []): int
{
    return DB::table('games')->insertGetId($columns + [
        'title' => $title,
        'cover_image' => 'cover.jpg',
        'developer' => 'Piranha Bytes',
        'publisher' => 'JoWooD',
        'country' => 'Niemcy',
        'release_date' => '2006-10-13',
        'status' => Status::ToPlay->value,
        'owned_on' => '["steam"]',
        'steam_score' => 80,
        'hltb_main' => 30,
        'created_at' => '2026-01-01T10:00:00+00:00',
        'status_changed_at' => '2026-01-01T10:00:00+00:00',
        'updated_at' => '2026-01-01T10:00:00+00:00',
    ]);
}

function reviewChange(int $gameId, ChangeField $field, mixed $value): void
{
    DB::table('api_changes')->insert([
        'game_id' => $gameId,
        'field' => $field->value,
        'api_value' => json_encode($value),
        'rejected' => 0,
        'detected_at' => '2026-12-20T08:00:00+00:00',
    ]);
}

/**
 * The game service opens its own PDO transaction, which cannot start inside the one every
 * test is wrapped in: the action runs outside of it and the rows are removed by hand.
 */
function reviewOutsideTestTransaction(Closure $action): void
{
    DB::commit();
    try {
        $action();
    } finally {
        foreach (['api_changes', 'sequel_suggestion_rejected', 'games', 'users'] as $table) {
            DB::table($table)->delete();
        }
        DB::beginTransaction();
    }
}

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-27 10:00'));
    config(['dashboard.igdb_client_id' => null, 'dashboard.igdb_client_secret' => null]);
    $this->actingAs(User::factory()->create(['modules' => ['meals', 'entertainment', 'finance']]));
});

afterEach(fn () => Carbon::setTestNow());

test('the data review lists released games with gaps and skips games before their release', function () {
    $genre = DB::table('genres')->insertGetId(['name' => 'RPG']);
    DB::table('game_genres')->insert(['game_id' => reviewGame('Complete Game'), 'genre_id' => $genre]);
    $gothic = reviewGame('Gothic 3', ['hltb_main' => null, 'country' => null]);
    DB::table('game_genres')->insert(['game_id' => $gothic, 'genre_id' => $genre]);
    reviewGame('Future Game', ['release_date' => '2027', 'developer' => null, 'status' => Status::ToCheck->value]);

    $this->get(route('data-review.index'))
        ->assertOk()
        ->assertSee(__('Incomplete').' · 1')
        ->assertSee(__('Outdated').' · 0')
        ->assertSeeInOrder([
            __('Game data completeness'),
            __('My history'),
            'Gothic 3',
            mb_strtolower(DataField::Country->label()),
            mb_strtolower(DataField::PlayTime->label()),
        ])
        ->assertSee(route('games.show', $gothic))
        ->assertDontSee('Future Game')
        ->assertDontSee(route('games.show', $gothic + 1));
});

test('a user without the entertainment module cannot open the data review', function () {
    $this->actingAs(User::factory()->create(['modules' => ['meals']]))
        ->get(route('data-review.index'))
        ->assertRedirect(route('home'));
});

test('an accepted change from the game database replaces my value', function () {
    reviewOutsideTestTransaction(function () {
        $game = reviewGame('Gothic 3');
        reviewChange($game, ChangeField::Developer, 'Piranha Bytes GmbH');

        Livewire::withQueryParams(['zakladka' => 'nieaktualne'])
            ->test('pages::data-review.index')
            ->assertSee('Piranha Bytes GmbH')
            ->assertSee(__('From the game database'))
            ->call('accept', $game, ChangeField::Developer->value)
            ->assertSee(__('Change accepted: :what', [
                'what' => 'Gothic 3 – '.mb_strtolower(ChangeField::Developer->label()),
            ]))
            ->assertSee(__('Everything reviewed.'));

        expect(DB::table('games')->where('id', $game)->value('developer'))->toBe('Piranha Bytes GmbH')
            ->and(DB::table('api_changes')->count())->toBe(0);
    });
});

test('a change I do not want keeps my value and does not come back', function () {
    $game = reviewGame('Gothic 3');
    reviewChange($game, ChangeField::Publisher, 'THQ Nordic');

    Livewire::withQueryParams(['zakladka' => 'nieaktualne'])
        ->test('pages::data-review.index')
        ->call('keep', $game, ChangeField::Publisher->value)
        ->assertSee(__('Your version kept: :what', [
            'what' => 'Gothic 3 – '.mb_strtolower(ChangeField::Publisher->label()),
        ]))
        ->assertDontSee('THQ Nordic');

    expect(DB::table('games')->where('id', $game)->value('publisher'))->toBe('JoWooD')
        ->and(DB::table('api_changes')->where('game_id', $game)->value('rejected'))->toBe(1);
});

test('a confirmed sequel is linked to the previous part and a refused one is remembered', function () {
    reviewOutsideTestTransaction(function () {
        $first = reviewGame('Gothic');
        $second = reviewGame('Gothic II');
        $third = reviewGame('Gothic 3');

        Livewire::withQueryParams(['zakladka' => 'kontynuacje'])
            ->test('pages::data-review.index')
            ->set('suggestions', [
                ['gameId' => $second, 'previousId' => $first, 'series' => 'Gothic'],
                ['gameId' => $third, 'previousId' => $second, 'series' => 'Gothic'],
            ])
            ->assertSee(__('series :name', ['name' => 'Gothic']))
            ->call('acceptSequel', $second, $first)
            ->call('rejectSequel', $third, $second)
            ->call('acceptSequel', $third, $first)
            ->assertSet('suggestions', [])
            ->assertSee(__('No new suggestions.'));

        expect(DB::table('games')->where('id', $second)->value('sequel_of'))->toBe($first)
            ->and(DB::table('games')->where('id', $third)->value('sequel_of'))->toBeNull()
            ->and(DB::table('sequel_suggestion_rejected')->where('game_id', $third)->value('previous_id'))
            ->toBe($second);
    });
});

test('the sequels tab shows a readable error when the game database is not available', function () {
    reviewGame('Gothic', ['igdb_id' => 1]);

    Livewire::withQueryParams(['zakladka' => 'kontynuacje'])
        ->test('pages::data-review.index')
        ->call('loadSequels')
        ->assertOk()
        ->assertSet('suggestions', null)
        ->assertSee('IGDB');
});
