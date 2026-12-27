<?php

use App\Dashboard\Dlc\DlcStatus;
use App\Dashboard\Game\Badge;
use App\Dashboard\Game\Completion;
use App\Dashboard\Game\Priority;
use App\Dashboard\Game\Status;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    app()->setLocale('en');
    Carbon::setTestNow(Carbon::parse('2026-12-27 10:00'));
    config([
        'dashboard.images_dir' => storage_path('framework/testing/game-card-images'),
        'dashboard.igdb_client_id' => null,
        'dashboard.igdb_client_secret' => null,
    ]);
    $this->user = User::factory()->create(['modules' => ['meals', 'entertainment', 'finance']]);
});

afterEach(function () {
    Carbon::setTestNow();
    File::deleteDirectory(config('dashboard.images_dir'));
});

function cardGame(array $columns = []): int
{
    return DB::table('games')->insertGetId($columns + [
        'title' => 'Elden Ring',
        'status' => Status::ToPlay->value,
        'priority' => Priority::Normal->value,
        'owned_on' => '[]',
        'created_at' => '2026-01-01T10:00:00+00:00',
        'status_changed_at' => '2026-01-01T10:00:00+00:00',
        'updated_at' => '2026-01-01T10:00:00+00:00',
    ]);
}

function cardDlc(int $gameId, array $columns = []): int
{
    return DB::table('dlcs')->insertGetId($columns + [
        'game_id' => $gameId,
        'title' => 'Shadow of the Erdtree',
        'created_at' => '2026-01-01T10:00:00+00:00',
        'updated_at' => '2026-01-01T10:00:00+00:00',
    ]);
}

function gameRow(int $id): object
{
    return DB::table('games')->where('id', $id)->first();
}

test('the game card shows the game to a user with the entertainment module', function () {
    $id = cardGame([
        'developer' => 'FromSoftware',
        'release_date' => '2022-02-25',
        'critic_score' => 96,
        'hltb_main' => 60,
        'playtime_hours' => 112.5,
        'purchase_price_cents' => 19900,
        'note' => 'Najpierw Limgrave',
    ]);
    cardDlc($id, ['status' => DlcStatus::Finished->value]);

    $this->actingAs($this->user)
        ->get(route('games.show', $id))
        ->assertOk()
        ->assertSeeInOrder(['Library', 'Elden Ring', 'FromSoftware · 2022', 'To play', 'DLC 1/1'])
        ->assertSee('~112,5')
        ->assertSee('199,00')
        ->assertSee('25 Feb 2022')
        ->assertSee('Shadow of the Erdtree')
        ->assertSee('Najpierw Limgrave')
        ->assertSee('Mark as finished');
});

test('the game card is closed to a user without the module and unknown games are not found', function () {
    $id = cardGame();
    $outsider = User::factory()->create();
    $outsider->forceFill(['modules' => ['meals']])->save();

    $this->actingAs($outsider)->get(route('games.show', $id))->assertRedirect(route('home'));
    $this->actingAs($this->user)->get(route('games.show', $id + 100))->assertNotFound();
});

test('changing the status applies the rules of the game service', function () {
    $id = cardGame(['priority' => null]);

    Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id])
        ->call('setStatus', Status::Finished->value)
        ->assertSee('Bronze set')
        ->call('setCompletion', Completion::Gold->value)
        ->call('setBadge', Badge::Gold->value)
        ->set('badgeNote', 'Najlepsza gra dekady')
        ->call('toggleTag', 'weakHardware')
        ->assertSee('Golden game');

    $row = gameRow($id);
    expect($row->status)->toBe(Status::Finished->value)
        ->and($row->completion)->toBe(Completion::Gold->value)
        ->and($row->badge)->toBe(Badge::Gold->value)
        ->and($row->badge_note)->toBe('Najlepsza gra dekady')
        ->and((int) $row->weak_hardware)->toBe(1)
        ->and($row->status_changed_at)->not->toBe('2026-01-01T10:00:00+00:00');
});

test('the card has no "playing now" marker and does not set it', function () {
    $id = cardGame();

    Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id])
        ->assertSee('Weak hardware')
        ->assertDontSee('Playing now')
        ->call('toggleTag', 'playingNow');

    expect((int) gameRow($id)->playing_now)->toBe(0);
});

test('priority and the note are saved from the card and a wrong status is refused with a message', function () {
    $id = cardGame();

    Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id])
        ->call('setPriority', Priority::OnRadar->value)
        ->set('note', 'Poczekać na patch')
        ->assertSet('error', null)
        ->call('setStatus', 'nieznany')
        ->assertSet('error', fn (?string $error) => str_contains((string) $error, 'status'));

    $row = gameRow($id);
    expect($row->priority)->toBe(Priority::OnRadar->value)
        ->and($row->note)->toBe('Poczekać na patch')
        ->and($row->status)->toBe(Status::ToPlay->value);
});

test('the game data form saves the fields and genres and keeps a partial release date', function () {
    $id = cardGame(['release_date' => '2022']);
    DB::table('genres')->insert(['name' => 'RPG']);

    Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id])
        ->call('openData')
        ->assertSet('data.releaseDate', '')
        ->assertSee('Partial date: 2022')
        ->set('data.title', 'Elden Ring GOTY')
        ->set('data.developer', 'FromSoftware')
        ->set('data.genres', ['RPG'])
        ->set('newDataGenre', 'Soulslike')
        ->call('addDataGenre')
        ->call('saveData')
        ->assertSet('sheet', null)
        ->assertSee('Elden Ring GOTY');

    $row = gameRow($id);
    $genres = DB::table('game_genres')->join('genres', 'genres.id', '=', 'game_genres.genre_id')
        ->where('game_id', $id)->orderBy('name')->pluck('name')->all();
    expect($row->title)->toBe('Elden Ring GOTY')
        ->and($row->developer)->toBe('FromSoftware')
        ->and($row->release_date)->toBe('2022')
        ->and($genres)->toBe(['RPG', 'Soulslike']);
});

test('the history form saves the purchase and playtime and shows the service message for a wrong price', function () {
    $id = cardGame();

    $card = Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id])
        ->call('openHistory')
        ->set('history.ownedOn', ['steam', 'gog'])
        ->set('history.purchaseDate', '2024-05-12')
        ->set('history.purchasePrice', 'drogo')
        ->call('saveHistory')
        ->assertSet('sheet', 'history')
        ->assertSee('Nieprawidłowa cena');

    $card->set('history.purchasePrice', '149,99')
        ->set('history.playtimeHours', '80,5')
        ->set('history.playtimeApprox', false)
        ->call('saveHistory')
        ->assertSet('sheet', null)
        ->assertSee('12 May 2024');

    $row = gameRow($id);
    expect($row->purchase_price_cents)->toBe(14999)
        ->and($row->purchase_date)->toBe('2024-05-12')
        ->and((float) $row->playtime_hours)->toBe(80.5)
        ->and((int) $row->playtime_approx)->toBe(0)
        ->and(json_decode($row->owned_on))->toBe(['steam', 'gog']);
});

test('marking a game as finished opens the history with today as the finish date', function () {
    $id = cardGame();

    Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id])
        ->call('markFinished')
        ->assertSet('sheet', 'history')
        ->assertSet('history.finishedAt', '2026-12-27')
        ->call('saveHistory');

    expect(gameRow($id)->status)->toBe(Status::Finished->value)
        ->and(gameRow($id)->finished_at)->toBe('2026-12-27');
});

test('DLCs can be added by hand, given a status, bought, hidden, restored and deleted', function () {
    $id = cardGame();
    $fromDatabase = cardDlc($id, ['igdb_id' => 555, 'status' => DlcStatus::ToBuy->value]);
    $card = Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id]);

    $card->call('openDlcAdd')
        ->call('saveDlc')
        ->assertSee('Podaj nazwę DLC')
        ->set('dlcForm.title', 'Pakiet map')
        ->call('setDlcFormStatus', DlcStatus::Announced->value)
        ->call('saveDlc')
        ->assertSet('sheet', null)
        ->assertSee('Pakiet map');
    $manual = (int) DB::table('dlcs')->where('title', 'Pakiet map')->value('id');
    expect(DB::table('dlcs')->where('id', $manual)->value('status'))->toBe(DlcStatus::Announced->value);

    $card->call('setDlcStatus', $manual, DlcStatus::Announced->value);
    expect(DB::table('dlcs')->where('id', $manual)->value('status'))->toBeNull();

    $card->call('openDlcBought', $fromDatabase)
        ->assertSet('dlcForm.purchaseDate', '2026-12-27')
        ->set('dlcForm.purchasePrice', '59')
        ->call('saveDlc')
        ->call('saveDlcNote', $fromDatabase, 'Po fabule');
    $bought = DB::table('dlcs')->where('id', $fromDatabase)->first();
    expect($bought->status)->toBe(DlcStatus::ToPlay->value)
        ->and($bought->purchase_date)->toBe('2026-12-27')
        ->and($bought->purchase_price_cents)->toBe(5900)
        ->and($bought->note)->toBe('Po fabule');

    $card->call('hideDlc', $fromDatabase)->assertSee('Hidden (1)');
    expect((int) DB::table('dlcs')->where('id', $fromDatabase)->value('hidden'))->toBe(1);
    $card->call('restoreDlc', $fromDatabase);
    expect((int) DB::table('dlcs')->where('id', $fromDatabase)->value('hidden'))->toBe(0);

    $card->call('deleteDlc', $manual)->call('deleteDlc', $fromDatabase);
    expect(DB::table('dlcs')->pluck('id')->all())->toBe([$fromDatabase]);
});

test('a DLC of another game cannot be changed from the card', function () {
    $id = cardGame();
    $foreign = cardDlc(cardGame(['title' => 'Hades']), ['status' => DlcStatus::ToBuy->value]);

    Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id])
        ->call('hideDlc', $foreign)
        ->call('setDlcStatus', $foreign, DlcStatus::Finished->value)
        ->call('deleteDlc', $foreign);

    $dlc = DB::table('dlcs')->where('id', $foreign)->first();
    expect((int) $dlc->hidden)->toBe(0)->and($dlc->status)->toBe(DlcStatus::ToBuy->value);
});

test('a game can be linked as a sequel, shown anyway and unlinked, and a loop is refused', function () {
    $first = cardGame(['title' => 'Wiedźmin 2']);
    $second = cardGame(['title' => 'Wiedźmin 3', 'sequel_of' => null]);
    DB::table('games')->where('id', $first)->update(['sequel_of' => null]);

    $card = Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $second])
        ->call('startSequelPick')
        ->set('sequelQuery', 'wiedzmin')
        ->assertSee('Wiedźmin 2')
        ->call('setSequel', $first)
        ->assertSet('pickingSequel', false)
        ->assertSee('Sequel to')
        ->assertSee('The previous part is still waiting')
        ->call('toggleSequelAlwaysShow');

    expect(gameRow($second)->sequel_of)->toBe($first)
        ->and((int) gameRow($second)->sequel_always_show)->toBe(1);

    Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $first])
        ->assertSee('Next part:')
        ->call('setSequel', $second)
        ->assertSet('error', fn (?string $error) => $error !== null);
    expect(gameRow($first)->sequel_of)->toBeNull();

    $card->call('unlinkSequel');
    expect(gameRow($second)->sequel_of)->toBeNull();
});

test('a cover can be uploaded and removed', function () {
    $id = cardGame();

    $card = Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id])
        ->set('coverUpload', UploadedFile::fake()->image('cover.png', 60, 80));

    $name = gameRow($id)->cover_image;
    expect($name)->toStartWith($id.'-cover-')
        ->and(File::exists(config('dashboard.images_dir').'/'.$name))->toBeTrue();
    $card->assertSet('coverUpload', null)->assertSee($name);

    $card->call('removeImage', 'cover');
    expect(gameRow($id)->cover_image)->toBeNull()
        ->and(File::exists(config('dashboard.images_dir').'/'.$name))->toBeFalse();
});

test('a file that is not an image is refused with the service message', function () {
    $id = cardGame();

    Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id])
        ->set('heroUpload', UploadedFile::fake()->create('notes.txt', 4, 'text/plain'))
        ->assertSee('Obsługiwane formaty');

    expect(gameRow($id)->hero_image)->toBeNull();
});

test('deleting the game asks first, then removes it with its DLCs and goes back to the library', function () {
    $id = cardGame();
    cardDlc($id);

    Livewire::actingAs($this->user)->test('pages::games.show', ['game' => (string) $id])
        ->call('confirmDelete')
        ->assertSee('Delete “Elden Ring”?')
        ->call('deleteGame')
        ->assertRedirect(route('games.index'));

    expect(DB::table('games')->count())->toBe(0)->and(DB::table('dlcs')->count())->toBe(0);
});
