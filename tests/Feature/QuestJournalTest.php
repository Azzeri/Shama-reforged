<?php

use App\Models\User;
use App\Quests\Field;
use App\Quests\QuestKeys;
use App\Quests\QuestRepository;
use App\Quests\QuestSource;
use App\Quests\QuestState;
use App\Quests\QuestStore;
use App\Quests\StoreError;
use App\Quests\UespClient;
use App\Quests\UespUnavailable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

/**
 * Tests for the Quest Journal screen, its store and the update from UESP.
 *
 * @author Mariusz Waloszczyk
 */
const QUEST_PREFIX = 'Tamriel_Rebuilt:';

/**
 * Quest row the way the store keeps it.
 *
 * @return array<string, mixed>
 */
function questRow(string $name): array
{
    $page = QUEST_PREFIX.str_replace(' ', '_', $name);

    return [
        Field::PAGE => $page,
        Field::SECTION => 'Guild and Faction Quests',
        Field::GROUP => 'Fighters Guild',
        Field::HEADER => "Hrundi's Quests, Sadrith Mora",
        Field::GIVER => 'Hrundi',
        Field::PLACE => 'Sadrith Mora',
        Field::NAME => $name,
        Field::DESCRIPTION => 'Description of '.$name,
        Field::URL => UespClient::BASE.UespClient::WIKI_PATH.$page,
        Field::REV => 100,
        Field::FIRST_SEEN => null,
    ];
}

/**
 * @param  list<string>  $names
 */
function seedQuests(array $names, QuestSource $source = QuestSource::TamrielRebuilt): void
{
    app(QuestRepository::class)->saveList(
        $source,
        QuestKeys::assign(array_map(fn (string $name) => questRow($name), $names)),
        '2026-12-01T10:00:00Z',
        1,
        null,
    );
}

/** HTML of a UESP list page with the given quests in one table of one guild. */
function uespListHtml(array $names): string
{
    $items = implode('', array_map(fn (string $name) => sprintf(
        '<li><a href="/wiki/%s%s">%s</a>: Description of %s</li>',
        QUEST_PREFIX,
        str_replace(' ', '_', $name),
        $name,
        $name,
    ), $names));

    return '<div class="mw-parser-output">'
        .'<div id="toc"><ul><li><a href="/wiki/'.QUEST_PREFIX.'Ignored">Ignored</a></li></ul></div>'
        .'<h2><span class="mw-headline">Guild and Faction Quests</span><span class="mw-editsection">[edit]</span></h2>'
        .'<h3><span class="mw-headline">Fighters Guild</span></h3>'
        .'<table><tr><th>Hrundi\'s Quests, Sadrith Mora</th></tr><tr><td><ul>'.$items
        .'<li><a href="/wiki/'.QUEST_PREFIX.'Missing?redlink=1" class="new">Missing</a>: no page yet</li>'
        .'</ul></td></tr></table></div>';
}

/**
 * Fakes the UESP API: the list page, the last revision of every page (with optional
 * redirects) and the revision a page had at a given time.
 *
 * @param  array<string, int>  $revisions  title => last revision
 * @param  array<string, string>  $redirects  title => title it redirects to
 */
function fakeUesp(string $html, array $revisions = [], array $redirects = [], int $revisionAt = 90): void
{
    Sleep::fake();

    Http::fake(function (Request $request) use ($html, $revisions, $redirects, $revisionAt) {
        $query = $request->data();

        if ($query['action'] === 'parse') {
            return Http::response(['parse' => ['text' => $html, 'revid' => 555]]);
        }

        if ($query['prop'] === 'revisions') {
            return Http::response(['query' => ['pages' => [['revisions' => [['revid' => $revisionAt]]]]]]);
        }

        $titles = explode('|', $query['titles']);
        $used = array_values(array_filter($titles, fn (string $title) => isset($redirects[$title])));
        $pages = array_map(function (string $title) use ($revisions, $redirects) {
            $title = $redirects[$title] ?? $title;

            return isset($revisions[$title])
                ? ['title' => $title, 'lastrevid' => $revisions[$title]]
                : ['title' => $title, 'missing' => true];
        }, $titles);

        return Http::response(['query' => [
            'redirects' => array_map(fn (string $title) => ['from' => $title, 'to' => $redirects[$title]], $used),
            'pages' => $pages,
        ]]);
    });
}

function questKey(string $name): string
{
    return QUEST_PREFIX.str_replace(' ', '_', $name);
}

function questTitle(string $name): string
{
    return str_replace('_', ' ', QUEST_PREFIX).$name;
}

beforeEach(function () {
    app()->setLocale('pl');
    Carbon::setTestNow(Carbon::parse('2026-12-27 10:00:00', 'UTC'));
    $this->user = User::factory()->create(['modules' => ['meals', 'entertainment', 'finance']]);
});

afterEach(fn () => Carbon::setTestNow());

test('the quest journal shows the quest list of the project to a user with the module', function () {
    seedQuests(['Bandit Hunt', 'Lost Ring']);
    app(QuestStore::class)->setState(QuestSource::TamrielRebuilt, [questKey('Bandit Hunt')], QuestState::Done->value);

    $this->actingAs($this->user)
        ->get(route('quests.index'))
        ->assertOk()
        ->assertSee('Project Tamriel')
        ->assertSee('Tamriel Rebuilt')
        ->assertSee('Bandit Hunt')
        ->assertSee('Fighters Guild');
});

test('the quest journal sends a user without the module to the start screen', function () {
    $user = User::factory()->create(['modules' => ['meals']]);

    $this->actingAs($user)->get(route('quests.index'))->assertRedirect(route('home'));
});

test('marking quests saves the state and answers with the entries for undo', function () {
    seedQuests(['Bandit Hunt', 'Lost Ring']);
    $keys = [questKey('Bandit Hunt'), questKey('Lost Ring')];

    Livewire::actingAs($this->user)->test('pages::quests.index')
        ->call('markQuests', 'tr', $keys, QuestState::Done->value)
        ->call('markQuests', 'tr', [$keys[1]], QuestState::Skipped->value)
        ->call('markQuests', 'tr', [$keys[0]], QuestState::Todo->value);

    $progress = app(QuestStore::class)->export(QuestSource::TamrielRebuilt);

    expect($progress)->toHaveCount(1)
        ->and($progress[$keys[1]])->toMatchArray([
            Field::STATE => QuestState::Skipped->value,
            Field::AT => '2026-12-27T10:00:00Z',
            Field::REV => 100,
            Field::NAME => 'Lost Ring',
            Field::GROUP => 'Fighters Guild',
        ]);
});

test('marking an unknown quest is refused and changes nothing', function () {
    seedQuests(['Bandit Hunt']);

    $store = app(QuestStore::class);

    expect(fn () => $store->setState(QuestSource::TamrielRebuilt, [questKey('Bandit Hunt'), 'Nope'], 'done'))
        ->toThrow(StoreError::class);
    expect(DB::table(QuestRepository::PROGRESS)->count())->toBe(0);
});

test('undo puts back the entries from before a change', function () {
    seedQuests(['Bandit Hunt', 'Lost Ring']);
    $store = app(QuestStore::class);
    $keys = [questKey('Bandit Hunt'), questKey('Lost Ring')];
    $store->setState(QuestSource::TamrielRebuilt, [$keys[0]], QuestState::Skipped->value);
    $original = $store->export(QuestSource::TamrielRebuilt);

    Carbon::setTestNow(Carbon::parse('2026-12-28 08:00:00', 'UTC'));
    $result = $store->setState(QuestSource::TamrielRebuilt, $keys, QuestState::Done->value);

    expect($result[QuestStore::BEFORE])->toBe([$keys[0] => $original[$keys[0]], $keys[1] => null]);

    Livewire::actingAs($this->user)->test('pages::quests.index')
        ->call('restoreEntries', 'tr', $result[QuestStore::BEFORE]);

    expect($store->export(QuestSource::TamrielRebuilt))->toBe($original);
});

test('import replaces the progress with an exported file and keeps a backup', function () {
    seedQuests(['Bandit Hunt', 'Lost Ring']);
    $store = app(QuestStore::class);
    $store->setState(QuestSource::TamrielRebuilt, [questKey('Bandit Hunt')], QuestState::Done->value);
    $exported = $store->export(QuestSource::TamrielRebuilt);
    $store->setState(QuestSource::TamrielRebuilt, [questKey('Lost Ring')], QuestState::Skipped->value);

    $component = Livewire::actingAs($this->user)->test('pages::quests.index');
    $component->call('importProgress', 'tr', $exported);

    expect($store->export(QuestSource::TamrielRebuilt))->toBe($exported)
        ->and(DB::table(QuestRepository::BACKUPS)->where('reason', 'import')->count())->toBe(1);

    $component->call('importProgress', 'tr', ['x' => ['state' => 'todo']]);

    expect($store->export(QuestSource::TamrielRebuilt))->toBe($exported);
});

test('export downloads the progress as a JSON file', function () {
    seedQuests(['Bandit Hunt']);
    app(QuestStore::class)->setState(QuestSource::TamrielRebuilt, [questKey('Bandit Hunt')], QuestState::Done->value);

    Livewire::actingAs($this->user)->test('pages::quests.index')
        ->call('exportProgress', 'tr')
        ->assertFileDownloaded('tr_progress_2026-12-27.json');
});

test('the first update from UESP downloads the list and reports nothing as new', function () {
    fakeUesp(uespListHtml(['Bandit Hunt', 'Lost Ring']), [
        questTitle('Bandit Hunt') => 11,
        questTitle('Lost Ring') => 12,
    ]);

    $summary = app(QuestStore::class)->update(QuestSource::TamrielRebuilt);
    $state = app(QuestStore::class)->state(QuestSource::TamrielRebuilt);

    expect($summary)->toMatchArray([
        QuestStore::SUMMARY_TOTAL => 2,
        QuestStore::SUMMARY_ADDED => [],
        QuestStore::SUMMARY_REMOVED => [],
    ])
        ->and($state[Field::UPDATED_AT])->toBe('2026-12-27T10:00:00Z')
        ->and($state[Field::QUESTS][0])->toBe([
            Field::SECTION => 'Guild and Faction Quests',
            Field::GROUP => 'Fighters Guild',
            Field::HEADER => "Hrundi's Quests, Sadrith Mora",
            Field::GIVER => 'Hrundi',
            Field::PLACE => 'Sadrith Mora',
            Field::NAME => 'Bandit Hunt',
            Field::DESCRIPTION => 'Description of Bandit Hunt',
            Field::URL => 'https://en.uesp.net/wiki/Tamriel_Rebuilt:Bandit_Hunt',
            Field::PAGE => 'Tamriel_Rebuilt:Bandit_Hunt',
            Field::KEY => 'Tamriel_Rebuilt:Bandit_Hunt',
            Field::REV => 11,
            Field::FIRST_SEEN => '2026-12-27T10:00:00Z',
        ]);

    Http::assertSent(fn (Request $request) => $request->hasHeader('User-Agent')
        && str_starts_with($request->url(), UespClient::API));
});

test('an update reports added and removed quests, follows a renamed page and keeps orphans', function () {
    seedQuests(['Bandit Hunt', 'Lost Ring', 'Old Name', 'Gone Quest']);
    $store = app(QuestStore::class);
    $store->setState(
        QuestSource::TamrielRebuilt,
        [questKey('Lost Ring'), questKey('Old Name'), questKey('Gone Quest')],
        QuestState::Done->value,
    );

    fakeUesp(
        uespListHtml(['Bandit Hunt', 'Lost Ring', 'New Name', 'Fresh Quest']),
        [
            questTitle('Bandit Hunt') => 100,
            questTitle('Lost Ring') => 100,
            questTitle('New Name') => 300,
            questTitle('Fresh Quest') => 400,
        ],
        [questTitle('Old Name') => questTitle('New Name')],
    );

    Livewire::actingAs($this->user)->test('pages::quests.index')->call('updateFromUesp', 'tr');
    $state = $store->state(QuestSource::TamrielRebuilt);
    $last = $state[Field::LAST_UPDATE];

    expect($last[QuestStore::SUMMARY_TOTAL])->toBe(4)
        ->and($last[QuestStore::SUMMARY_ADDED])->toBe([questKey('Fresh Quest')])
        ->and($last[QuestStore::SUMMARY_REMOVED])->toBe(['Gone Quest'])
        ->and($last[QuestStore::SUMMARY_MOVED])->toBe([[questKey('Old Name'), questKey('New Name')]])
        ->and($last[QuestStore::SUMMARY_ORPHANED])->toBe([questKey('Gone Quest')])
        ->and(array_keys($state[QuestStore::PROGRESS]))->toBe([
            questKey('Lost Ring'), questKey('Gone Quest'), questKey('New Name'),
        ])
        ->and($state[QuestStore::PROGRESS][questKey('New Name')][Field::NAME])->toBe('New Name')
        ->and($state[QuestStore::PROGRESS][questKey('Gone Quest')][Field::NAME])->toBe('Gone Quest')
        ->and(DB::table(QuestRepository::BACKUPS)->where('reason', 'update')->count())->toBe(1);
});

test('an update gives a skipped quest the revision it had when it was skipped', function () {
    seedQuests(['Bandit Hunt', 'Lost Ring']);
    DB::table(QuestRepository::QUESTS)->update([Field::REV => null]);
    $store = app(QuestStore::class);
    $store->setState(QuestSource::TamrielRebuilt, [questKey('Bandit Hunt')], QuestState::Skipped->value);
    $store->setState(QuestSource::TamrielRebuilt, [questKey('Lost Ring')], QuestState::Done->value);

    fakeUesp(
        uespListHtml(['Bandit Hunt', 'Lost Ring']),
        [questTitle('Bandit Hunt') => 120, questTitle('Lost Ring') => 130],
        revisionAt: 90,
    );

    $summary = $store->update(QuestSource::TamrielRebuilt);
    $progress = $store->export(QuestSource::TamrielRebuilt);

    expect($summary[QuestStore::SUMMARY_BASELINED])->toBe(1)
        ->and($progress[questKey('Bandit Hunt')][Field::REV])->toBe(90)
        ->and($progress[questKey('Lost Ring')][Field::REV])->toBe(130);

    Livewire::actingAs($this->user)->test('pages::quests.index')
        ->call('keepSkipped', 'tr', [questKey('Bandit Hunt')]);

    expect($store->export(QuestSource::TamrielRebuilt)[questKey('Bandit Hunt')][Field::REV])->toBe(120);
});

test('an update is refused when the UESP list looks broken or UESP is down', function () {
    seedQuests(['Bandit Hunt', 'Lost Ring', 'Third Quest']);
    fakeUesp(uespListHtml(['Bandit Hunt']), [questTitle('Bandit Hunt') => 100]);

    expect(fn () => app(QuestStore::class)->update(QuestSource::TamrielRebuilt))
        ->toThrow(StoreError::class);
    expect(DB::table(QuestRepository::QUESTS)->count())->toBe(3);

    Http::swap(new Factory);
    Http::fake(['*' => Http::response('down', 503)]);

    expect(fn () => app(QuestStore::class)->update(QuestSource::TamrielRebuilt))
        ->toThrow(UespUnavailable::class);
    expect(DB::table(QuestRepository::QUESTS)->count())->toBe(3);
});

test('the import command copies the data folder of the old app', function () {
    $dir = sys_get_temp_dir().'/quest-journal-'.uniqid();
    mkdir($dir.'/tr', recursive: true);
    $quests = QuestKeys::assign([questRow('Bandit Hunt'), questRow('Lost Ring')]);
    $progress = [questKey('Lost Ring') => [
        Field::STATE => QuestState::Done->value,
        Field::AT => '2026-11-03T15:53:13Z',
        Field::REV => null,
        ...Field::snapshot($quests[1]),
    ]];
    file_put_contents($dir.'/tr/quests.json', json_encode([
        Field::UPDATED_AT => null, Field::LIST_REV => null, Field::LAST_UPDATE => null, Field::QUESTS => $quests,
    ]));
    file_put_contents($dir.'/tr/progress.json', json_encode($progress));
    seedQuests(['Something Else']);

    $this->artisan('quests:import', ['dir' => $dir, '--force' => true])->assertSuccessful();

    $state = app(QuestStore::class)->state(QuestSource::TamrielRebuilt);

    expect($state[Field::QUESTS])->toEqual($quests)
        ->and($state[QuestStore::PROGRESS])->toBe($progress)
        ->and($state[Field::UPDATED_AT])->toBeNull();
});
