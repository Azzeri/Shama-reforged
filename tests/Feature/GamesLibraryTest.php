<?php

use App\Dashboard\Dashboard;
use App\Dashboard\Dlc\DlcStatus;
use App\Dashboard\Game\Badge;
use App\Dashboard\Game\Completion;
use App\Dashboard\Game\OwnedOn;
use App\Dashboard\Game\Priority;
use App\Dashboard\Game\Status;
use App\Dashboard\Library\BulkField;
use App\Dashboard\Library\LibraryRows;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    app()->setLocale('pl');
    $this->player = User::factory()->create(['modules' => ['meals', 'entertainment', 'finance']]);
});

/**
 * Seeds one game row straight into the table (the services are never asked to call the game database).
 */
function seedGame(string $title, Status $status = Status::ToPlay, array $columns = []): int
{
    return (int) DB::table('games')->insertGetId([
        'title' => $title,
        'status' => $status->value,
        'owned_on' => '[]',
        'created_at' => '2026-12-01T10:00:00+00:00',
        'status_changed_at' => '2026-12-01T10:00:00+00:00',
        'updated_at' => '2026-12-01T10:00:00+00:00',
        ...$columns,
    ]);
}

test('the library shows the games with its tabs, filters and the add action', function () {
    seedGame('Gothic 3', Status::ToPlay, ['priority' => Priority::OnRadar->value]);
    seedGame('Far Cry 6', Status::Finished);

    $this->actingAs($this->player)
        ->get(route('games.index'))
        ->assertOk()
        ->assertSee(__('Games'))
        ->assertSee(__('Add game'))
        ->assertSee(__('List with summary'))
        ->assertSee(__('Show only:'))
        ->assertSee('Gothic 3')
        ->assertSee('Far Cry 6')
        ->assertSee(route('games.create'));
});

test('a user without the entertainment module is sent back to the hub', function () {
    $user = User::factory()->create(['modules' => ['meals']]);

    $this->actingAs($user)->get(route('games.index'))->assertRedirect(route('home'));
    $this->actingAs($user)->get(route('games.create'))->assertRedirect(route('home'));
});

test('the library row carries what the tile shows: waiting sequel, DLC count, best price', function () {
    $first = seedGame('Dead Space', Status::ToPlay);
    seedGame('Dead Space 2', Status::ToPlay, ['sequel_of' => $first, 'hltb_main' => 9.5]);
    $wanted = seedGame('Hades II', Status::ToBuy);
    $dlc = fn (string $title, DlcStatus $status): array => [
        'game_id' => $first,
        'title' => $title,
        'status' => $status->value,
        'created_at' => '2026-12-01',
        'updated_at' => '2026-12-01',
    ];
    DB::table('dlcs')->insert([
        $dlc('Severed', DlcStatus::Finished),
        $dlc('Skins', DlcStatus::Skipped),
        $dlc('Ignition', DlcStatus::ToPlay),
    ]);
    DB::table('shops')->insert(['id' => 61, 'name' => 'Steam']);
    DB::table('price_items')->insert([
        'game_id' => $wanted, 'best_cents' => 9999, 'best_cut' => 25, 'best_shop_id' => 61, 'deal' => 1,
    ]);

    $rows = collect((new LibraryRows(Dashboard::games()))->all('2026-12-27'))->keyBy('title');

    expect($rows['Dead Space'])->toMatchArray(['dlcDone' => 1, 'dlcTotal' => 2])
        ->and($rows['Dead Space'])->not->toHaveKey('waits')
        ->and($rows['Dead Space 2']['waits'])->toBe('Dead Space')
        ->and($rows['Dead Space 2']['meta'])->toBe(__('story ~:hours', ['hours' => '9,5 h']))
        ->and($rows['Hades II']['deal'])->toBeTrue()
        ->and($rows['Hades II']['meta'])->toContain('99,99')->toContain('Steam (−25%)');
});

test('a bulk change sets the field on every selected game and returns the fresh list', function () {
    $first = seedGame('Gothic 3', Status::ToCheck);
    $second = seedGame('Far Cry 6', Status::ToCheck);
    $untouched = seedGame('Dead Space', Status::ToCheck);
    $this->actingAs($this->player);

    $page = Livewire::test('pages::games.index');
    $page->call('bulkUpdate', [$first, $second], BulkField::Status->value, Status::ToBuy->value);
    $page->call('bulkUpdate', [$first], BulkField::CoopTogether->value, true);
    $page->call('bulkUpdate', [$first, 999], BulkField::Priority->value, Priority::OnRadar->value);

    $result = $page->effects['returns'][0];
    expect($result['failed'])->toBe(1)
        ->and(collect($result['rows'])->firstWhere('id', $first))
        ->toMatchArray(['status' => Status::ToBuy->value, 'priority' => Priority::OnRadar->value, 'coop' => true]);
    expect(DB::table('games')->where('id', $second)->value('status'))->toBe(Status::ToBuy->value)
        ->and(DB::table('games')->where('id', $untouched)->value('status'))->toBe(Status::ToCheck->value);
});

test('a bulk change with an unknown value changes nothing and reports the games as failed', function () {
    $game = seedGame('Gothic 3', Status::ToCheck);
    $this->actingAs($this->player);

    $page = Livewire::test('pages::games.index')->call('bulkUpdate', [$game], BulkField::Status->value, 'played');

    expect($page->effects['returns'][0]['failed'])->toBe(1)
        ->and(DB::table('games')->where('id', $game)->value('status'))->toBe(Status::ToCheck->value);
});

test('the status order can be saved and reset', function () {
    $this->actingAs($this->player);
    $default = Dashboard::settings()->statusOrder();
    $changed = array_reverse($default);

    $page = Livewire::test('pages::games.index')->call('saveStatusOrder', $changed);
    expect($page->effects['returns'][0])->toBe(['order' => $changed, 'error' => null])
        ->and(Dashboard::settings()->statusOrder())->toBe($changed);

    $page = Livewire::test('pages::games.index')->call('saveStatusOrder', array_slice($changed, 1));
    expect($page->effects['returns'][0]['error'])->not->toBeNull()
        ->and(Dashboard::settings()->statusOrder())->toBe($changed);

    Livewire::test('pages::games.index')->call('resetStatusOrder');
    expect(Dashboard::settings()->statusOrder())->toBe($default);
});

test('the library page carries the details drawer but no game details until one is opened', function () {
    seedGame('Gothic 3', Status::ToPlay, ['developer' => 'Piranha Bytes']);

    $this->actingAs($this->player)
        ->get(route('games.index'))
        ->assertOk()
        ->assertSee(__('Game details'))
        ->assertSee(__('Full page'))
        ->assertDontSee('Piranha Bytes');
});

test('the drawer shows the opened game with its facts, review links and DLCs', function () {
    $id = seedGame('Hades II', Status::ToCheck, [
        'developer' => 'Supergiant Games',
        'release_date' => '2025-09-25',
        'country' => 'USA',
        'steam_app_id' => 1145350,
        'critic_score' => 93,
    ]);
    seedGame('Gothic 3', Status::ToPlay, ['developer' => 'Piranha Bytes']);
    DB::table('dlcs')->insert([
        'game_id' => $id, 'title' => 'Soundtrack', 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01',
    ]);
    $this->actingAs($this->player);

    Livewire::test('games.library.drawer')
        ->assertDontSee('Hades II')
        ->call('show', $id)
        ->assertSee('Hades II')
        ->assertSee('Supergiant Games · 2025 · USA')
        ->assertSee(__('Reviews'))
        ->assertSee('store.steampowered.com/app/1145350')
        ->assertSee('Soundtrack')
        ->assertSee(__('Priority'))
        ->assertDontSee(__('My history'))
        ->assertDontSee('Piranha Bytes')
        ->call('show', 999)
        ->assertSee(__('This game is no longer in the library.'));
});

test('the quick choices in the drawer save at once and tell the library to refresh', function () {
    $id = seedGame('Gothic 3', Status::ToCheck);
    $dlcId = (int) DB::table('dlcs')->insertGetId([
        'game_id' => $id, 'title' => 'Forsaken Gods', 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01',
    ]);
    $this->actingAs($this->player);

    Livewire::test('games.library.drawer')
        ->call('show', $id)
        ->call('setStatus', Status::Finished->value)
        ->assertDispatched('games-changed')
        ->assertSee(__('My history'))
        ->call('setCompletion', Completion::Gold->value)
        ->call('setBadge', Badge::Silver->value)
        ->call('toggleTag', 'coopTogether')
        ->call('setDlcStatus', $dlcId, DlcStatus::Finished->value);

    $game = DB::table('games')->where('id', $id)->first();
    expect($game->status)->toBe(Status::Finished->value)
        ->and($game->completion)->toBe(Completion::Gold->value)
        ->and($game->badge)->toBe(Badge::Silver->value)
        ->and((int) $game->coop_together)->toBe(1)
        ->and(DB::table('dlcs')->where('id', $dlcId)->value('status'))->toBe(DlcStatus::Finished->value);
});

test('the drawer shows the service message for a refused change and leaves other games alone', function () {
    $id = seedGame('Gothic 3', Status::ToCheck);
    $other = seedGame('Far Cry 6', Status::ToCheck);
    $foreignDlc = (int) DB::table('dlcs')->insertGetId([
        'game_id' => $other, 'title' => 'Vaas', 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01',
    ]);
    $this->actingAs($this->player);

    Livewire::test('games.library.drawer')
        ->call('show', $id)
        ->call('setStatus', 'played')
        ->assertSet('error', fn (?string $error): bool => $error !== null)
        ->assertNotDispatched('games-changed')
        ->call('toggleTag', 'playingNow')
        ->call('setDlcStatus', $foreignDlc, DlcStatus::Finished->value)
        ->assertNotDispatched('games-changed');

    expect(DB::table('games')->where('id', $id)->value('status'))->toBe(Status::ToCheck->value)
        ->and((int) DB::table('games')->where('id', $id)->value('playing_now'))->toBe(0)
        ->and(DB::table('dlcs')->where('id', $foreignDlc)->value('status'))->toBeNull();
});

test('only a to-buy game at a deal price is marked as a deal in the library', function () {
    $deal = seedGame('Hades II', Status::ToBuy);
    $plain = seedGame('Gothic 3', Status::ToBuy);
    $owned = seedGame('Far Cry 6', Status::ToPlay);
    DB::table('price_items')->insert([
        ['game_id' => $deal, 'best_cents' => 9999, 'best_cut' => 25, 'deal' => 1],
        ['game_id' => $plain, 'best_cents' => 4999, 'best_cut' => 0, 'deal' => 0],
        ['game_id' => $owned, 'best_cents' => 1999, 'best_cut' => 80, 'deal' => 1],
    ]);

    $rows = collect((new LibraryRows(Dashboard::games()))->all('2026-12-27'))->keyBy('title');

    expect($rows['Hades II']['deal'])->toBeTrue()
        ->and($rows['Gothic 3'])->not->toHaveKey('deal')
        ->and($rows['Gothic 3']['meta'])->toContain('49,99')
        ->and($rows['Far Cry 6'])->not->toHaveKey('deal');
    $this->actingAs($this->player)
        ->get(route('games.index'))
        ->assertOk()
        ->assertSee('data-deal', false)
        ->assertSee('g.deal', false)
        ->assertSee('"deal":"Okazja"', false);
});

test('the library no longer carries the "playing now" marker', function () {
    seedGame('Gothic 3', Status::ToPlay, ['playing_now' => 1]);

    $rows = (new LibraryRows(Dashboard::games()))->all('2026-12-27');

    expect($rows[0])->not->toHaveKey('playing');
    $this->actingAs($this->player)->get(route('games.index'))->assertDontSee('W trakcie');
});

test('the add screen starts with the game database search when its keys are set', function () {
    config(['dashboard.igdb_client_id' => 'id', 'dashboard.igdb_client_secret' => 'secret']);

    $this->actingAs($this->player)
        ->get(route('games.create'))
        ->assertOk()
        ->assertSee(__('Find the game in the game database'))
        ->assertSee(__('Not on the list? Add by hand'))
        ->assertDontSee(__('Game data'));
});

test('a game entered by hand is saved and its card opens', function () {
    $this->actingAs($this->player);

    $page = Livewire::test('pages::games.create')
        ->assertSee(__('Game data'))
        ->set('title', '  Gothic 3 ')
        ->set('developer', 'Piranha Bytes')
        ->set('releaseDate', '2006-10-13')
        ->set('genres', ['RPG'])
        ->set('status', Status::ToPlay->value)
        ->set('priority', Priority::OnRadar->value)
        ->set('weakHardware', true)
        ->set('ownedOn', [OwnedOn::Gog->value])
        ->set('purchasePrice', '19,99')
        ->set('playtimeHours', '40')
        ->call('save');

    $game = DB::table('games')->where('title', 'Gothic 3')->first();
    expect($game)->not->toBeNull()
        ->and($game->status)->toBe(Status::ToPlay->value)
        ->and($game->priority)->toBe(Priority::OnRadar->value)
        ->and($game->developer)->toBe('Piranha Bytes')
        ->and($game->release_date)->toBe('2006-10-13')
        ->and((int) $game->weak_hardware)->toBe(1)
        ->and($game->owned_on)->toBe('["gog"]')
        ->and((int) $game->purchase_price_cents)->toBe(1999)
        ->and((float) $game->playtime_hours)->toBe(40.0)
        ->and($game->igdb_id)->toBeNull();
    expect(DB::table('genres')->where('name', 'RPG')->exists())->toBeTrue();
    $page->assertRedirect(route('games.show', $game->id));
});

test('a game without a title or with a wrong price is not saved', function () {
    $this->actingAs($this->player);

    Livewire::test('pages::games.create')
        ->call('save')
        ->assertSee(__('Enter the game title.'))
        ->set('title', 'Gothic 3')
        ->set('purchasePrice', 'cheap')
        ->call('save')
        ->assertSee('Nieprawidłowa cena: cheap')
        ->assertNoRedirect();

    expect(DB::table('games')->count())->toBe(0);
});

test('"add and next" saves the game and clears the form for the next one', function () {
    $this->actingAs($this->player);

    Livewire::test('pages::games.create')
        ->set('title', 'Gothic 3')
        ->set('status', Status::ToBuy->value)
        ->set('note', 'from a friend')
        ->call('save', true)
        ->assertNoRedirect()
        ->assertSet('title', '')
        ->assertSet('note', '')
        ->assertSet('status', Status::ToBuy->value)
        ->assertSee(__('Added “:title”.', ['title' => 'Gothic 3']));

    expect(DB::table('games')->where('title', 'Gothic 3')->value('status'))->toBe(Status::ToBuy->value);
});

test('a new genre is added to the list and to the game', function () {
    $this->actingAs($this->player);

    Livewire::test('pages::games.create')
        ->set('newGenre', ' Roguelike ')
        ->call('addGenre')
        ->assertSet('genres', ['Roguelike'])
        ->assertSet('newGenre', '');

    expect(DB::table('genres')->where('name', 'Roguelike')->exists())->toBeTrue();
});
