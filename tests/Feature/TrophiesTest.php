<?php

use App\Dashboard\Game\Badge;
use App\Dashboard\Game\Completion;
use App\Dashboard\Game\Status;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * @param  array<string, mixed>  $columns
 */
function trophiesGame(string $title, array $columns = []): int
{
    return DB::table('games')->insertGetId($columns + [
        'title' => $title,
        'status' => Status::Finished->value,
        'owned_on' => '[]',
        'created_at' => '2026-01-01T10:00:00+00:00',
        'status_changed_at' => '2026-01-01T10:00:00+00:00',
        'updated_at' => '2026-01-01T10:00:00+00:00',
    ]);
}

test('the trophies page shows badge games and the cup cabinet, newest first', function () {
    $user = User::factory()->create(['modules' => ['meals', 'entertainment', 'finance']]);
    $older = trophiesGame('Gothic II', [
        'badge' => Badge::Gold->value,
        'badge_note' => 'Najlepsza gra świata',
        'completion' => Completion::Gold->value,
        'finished_at' => '2020-05',
    ]);
    trophiesGame('BioShock Infinite', ['badge' => Badge::Gold->value, 'finished_at' => '2024-03-02']);
    trophiesGame('Valiant Hearts', ['badge' => Badge::Silver->value, 'completion' => Completion::Silver->value]);
    trophiesGame('Plain Finished Game');
    trophiesGame('Wishlist With Badge', ['status' => Status::ToBuy->value, 'badge' => Badge::Gold->value]);

    $this->actingAs($user)
        ->get(route('trophies.index'))
        ->assertOk()
        ->assertSeeInOrder([__('Gold games'), 'BioShock Infinite', 'Gothic II', __('Silver games'), 'Valiant Hearts'])
        ->assertSee('Najlepsza gra świata')
        ->assertSeeInOrder([
            __('Cup cabinet'),
            __('Gold sets').' · 1',
            'Gothic II',
            __('Silver sets').' · 1',
            'Valiant Hearts',
        ])
        ->assertSee(route('games.show', $older))
        ->assertDontSee('Plain Finished Game')
        ->assertDontSee('Wishlist With Badge');
});

test('empty trophy shelves say how to fill them', function () {
    $this->actingAs(User::factory()->create(['modules' => ['entertainment']]))
        ->get(route('trophies.index'))
        ->assertOk()
        ->assertSee(__('You give the gold badge on the game page, in the "Game badge" section.'))
        ->assertSee(__('Still empty.'));
});

test('a user without the entertainment module cannot open the trophies', function () {
    $this->actingAs(User::factory()->create(['modules' => ['meals']]))
        ->get(route('trophies.index'))
        ->assertRedirect(route('home'));
});
