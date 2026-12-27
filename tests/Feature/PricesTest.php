<?php

use App\Dashboard\Dashboard;
use App\Dashboard\PriceScreens\PriceBoard;
use App\Dashboard\PriceScreens\PriceSort;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * Tests for the Prices and Shops screens of the Entertainment module.
 * Outside price sources are never called: rows are seeded directly and the key is cleared.
 *
 * @author Mariusz Waloszczyk
 */
beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-12-27 10:00'));
    config(['dashboard.itad_api_key' => null]);
    $this->user = User::factory()->create(['modules' => ['meals', 'entertainment', 'finance']]);
});

afterEach(fn () => Carbon::setTestNow());

function priceGame(string $title, array $extra = []): int
{
    $now = now()->toIso8601String();

    return DB::table('games')->insertGetId($extra + [
        'title' => $title,
        'status' => 'do_kupienia',
        'priority' => 'normalny',
        'owned_on' => '[]',
        'created_at' => $now,
        'status_changed_at' => $now,
        'updated_at' => $now,
    ]);
}

function priceItem(int $gameId, array $extra = []): int
{
    return DB::table('price_items')->insertGetId($extra + [
        'game_id' => $gameId,
        'match_state' => 'auto',
        'itad_id' => 'itad-'.$gameId,
        'itad_title' => 'Matched '.$gameId,
    ]);
}

function priceOffer(int $shopId, string $shop, float $price, float $regular, int $cut): array
{
    return [
        'shopId' => $shopId, 'shop' => $shop, 'price' => $price, 'regular' => $regular, 'cut' => $cut,
        'url' => 'https://example.test/'.$shopId, 'voucher' => null,
    ];
}

function priceShops(): void
{
    DB::table('shops')->delete();
    DB::table('shops')->insert([
        ['id' => 61, 'name' => 'Steam', 'enabled' => 1, 'games' => 900, 'source' => 'itad'],
        ['id' => 35, 'name' => 'GOG', 'enabled' => 1, 'games' => 500, 'source' => 'itad'],
        ['id' => 2, 'name' => 'AllYouPlay', 'enabled' => 0, 'games' => 300, 'source' => 'itad'],
        ['id' => 1000, 'name' => 'Eneba', 'enabled' => 0, 'games' => 0, 'source' => 'eneba'],
    ]);
}

/**
 * The game service opens its own PDO transaction, which cannot start inside the one every
 * test is wrapped in: the action runs outside of it and the rows are removed by hand.
 */
function outsideTestTransaction(Closure $action): void
{
    DB::commit();
    try {
        $action();
    } finally {
        foreach (['price_items', 'games', 'users'] as $table) {
            DB::table($table)->delete();
        }
        DB::beginTransaction();
    }
}

function dealItem(): int
{
    $offers = [priceOffer(61, 'Steam', 38.99, 129.99, 70), priceOffer(35, 'GOG', 45.5, 129.99, 65)];

    return priceItem(priceGame('A Plague Tale: Requiem'), [
        'best_cents' => 3899, 'best_regular_cents' => 12999, 'best_cut' => 70, 'best_shop_id' => 61,
        'best_url' => 'https://example.test/61', 'offers' => json_encode($offers),
        'bundles' => json_encode([[
            'title' => 'Winter Bundle', 'shop' => 'Fanatical', 'price' => 19.99,
            'url' => 'https://example.test/bundle', 'expiry' => null,
        ]]),
        'history_low_cents' => 3899, 'deal' => 1, 'deal_since' => '2026-12-20T10:00:00+01:00',
        'checked_at' => '2026-12-27T08:00:00+01:00',
    ]);
}

test('the prices screen lists watched games with the best price, shop, deal mark and other offers', function () {
    priceShops();
    $itemId = dealItem();
    priceItem(priceGame('Valor Mortis'), ['match_state' => 'pending', 'itad_id' => null]);
    priceGame('Owned Already', ['status' => 'do_ogrania']);

    $this->actingAs($this->user)
        ->get(route('prices.index'))
        ->assertOk()
        ->assertSee('A Plague Tale: Requiem')
        ->assertSee("38,99\u{00A0}zł")
        ->assertSee('−70%')
        ->assertSee('https://example.test/61', false)
        ->assertSee('data-deal', false)
        ->assertDontSee("45,50\u{00A0}zł")
        ->assertSee('Valor Mortis')
        ->assertSee(route('prices.shops').'#matching', false)
        ->assertSee('Steam, GOG')
        ->assertDontSee('Owned Already');

    Livewire::test('pages::prices.index')
        ->call('toggleDetails', $itemId)
        ->assertSee("45,50\u{00A0}zł")
        ->assertSee('data-price-details', false)
        ->assertSee('Matched '.DB::table('price_items')->where('id', $itemId)->value('game_id'))
        ->call('toggleDetails', $itemId)
        ->assertDontSee('data-price-details', false);
});

test('the price screens refuse a user without the entertainment module', function (string $route) {
    $user = User::factory()->create(['modules' => ['meals']]);

    $this->actingAs($user)->get(route($route))->assertRedirect(route('home'));
})->with(['prices.index', 'prices.shops']);

test('the price list is searched and sorted, with someday games and waiting sequels at the bottom', function () {
    $first = priceGame('Mafia', ['status' => 'do_ogrania']);
    priceItem(priceGame('Zelda', ['priority' => 'na_oku']), ['best_cents' => 5000, 'best_cut' => 10]);
    priceItem(priceGame('Brothers'), ['best_cents' => 9000, 'best_cut' => 50]);
    priceItem(priceGame('Alan Wake', ['priority' => 'kiedys']), ['best_cents' => 1000, 'best_cut' => 90]);
    priceItem(priceGame('Mafia II', ['sequel_of' => $first]), ['best_cents' => 2000, 'best_cut' => 80]);
    priceItem(priceGame('Żółw'), ['match_state' => 'none', 'itad_id' => null]);

    $this->actingAs($this->user);
    $titles = fn (PriceSort $sort, bool $descending = false) => array_column(
        PriceBoard::sort(PriceBoard::make()->items(), $sort, $descending),
        'title',
    );

    expect($titles(PriceSort::Standard))->toBe(['Zelda', 'Brothers', 'Żółw', 'Mafia II', 'Alan Wake'])
        ->and($titles(PriceSort::Price))->toBe(['Zelda', 'Brothers', 'Żółw', 'Alan Wake', 'Mafia II'])
        ->and($titles(PriceSort::Price, true))->toBe(['Brothers', 'Zelda', 'Żółw', 'Mafia II', 'Alan Wake'])
        ->and($titles(PriceSort::Cut))->toBe(['Brothers', 'Zelda', 'Żółw', 'Alan Wake', 'Mafia II']);

    Livewire::test('pages::prices.index')
        ->assertSeeInOrder(['Zelda', 'Brothers', 'Mafia II', 'Alan Wake'])
        ->call('sortBy', PriceSort::Title->value)
        ->assertSet('desc', false)
        ->assertSeeInOrder(['Brothers', 'Zelda', 'Alan Wake', 'Mafia II'])
        ->call('sortBy', PriceSort::Title->value)
        ->assertSet('desc', true)
        ->assertSeeInOrder(['Zelda', 'Brothers', 'Mafia II', 'Alan Wake'])
        ->set('query', 'zolw')
        ->assertDontSee('Brothers')
        ->assertDontSee('Zelda')
        ->assertSee('data-price-item', false);
});

test('a threshold set for one item decides whether it is a deal', function () {
    $itemId = priceItem(priceGame('Doom Eternal'), [
        'best_cents' => 4500, 'best_regular_cents' => 5000, 'best_cut' => 10, 'history_low_cents' => 1686,
    ]);

    $this->actingAs($this->user);
    Livewire::test('pages::prices.index')
        ->call('openThreshold', $itemId)
        ->assertSet('thresholdRule', '')
        ->assertSet('thresholdCut', '30')
        ->set('thresholdRule', 'amt')
        ->set('thresholdAmount', '50,00')
        ->call('saveThreshold')
        ->assertSet('thresholdId', null)
        ->assertSee('data-deal', false);

    expect(DB::table('price_items')->find($itemId))
        ->threshold_rule->toBe('amt')
        ->threshold_value->toBe(5000)
        ->deal->toBe(1);

    Livewire::test('pages::prices.index')
        ->call('openThreshold', $itemId)
        ->assertSet('thresholdRule', 'amt')
        ->assertSet('thresholdAmount', '50,00')
        ->set('thresholdRule', '')
        ->call('saveThreshold')
        ->assertDontSee('data-deal', false);

    expect(DB::table('price_items')->find($itemId))->threshold_rule->toBeNull()->deal->toBe(0);
});

test('marking an item as bought moves the game to "to play" with the purchase date and price', function () {
    $gameId = priceGame('Resident Evil 3');
    $itemId = priceItem($gameId, ['best_cents' => 2712]);
    $this->actingAs($this->user);

    outsideTestTransaction(function () use ($gameId, $itemId) {
        Livewire::test('pages::prices.index')
            ->call('openBought', $itemId)
            ->assertSet('boughtDate', '2026-12-27')
            ->assertSet('boughtPrice', '27,12')
            ->set('boughtPrice', '25,00')
            ->call('saveBought')
            ->assertSet('boughtId', null)
            ->assertDontSee('Resident Evil 3');

        expect(DB::table('games')->find($gameId))
            ->status->toBe('do_ogrania')
            ->purchase_date->toBe('2026-12-27')
            ->purchase_price_cents->toBe(2500);
    });
});

test('marking a DLC as bought changes the DLC, not its game', function () {
    $gameId = priceGame('Cyberpunk 2077', ['status' => 'do_ogrania']);
    $now = now()->toIso8601String();
    $dlcId = DB::table('dlcs')->insertGetId([
        'game_id' => $gameId, 'title' => 'Phantom Liberty', 'status' => 'do_kupienia',
        'created_at' => $now, 'updated_at' => $now,
    ]);
    $itemId = DB::table('price_items')->insertGetId([
        'dlc_id' => $dlcId, 'match_state' => 'auto', 'best_cents' => 9900,
    ]);

    $this->actingAs($this->user);
    Livewire::test('pages::prices.index')
        ->assertSee('Phantom Liberty')
        ->assertSee('DLC · Cyberpunk 2077')
        ->call('openBought', $itemId)
        ->call('saveBought');

    expect(DB::table('dlcs')->find($dlcId))->status->toBe('do_ogrania')->purchase_price_cents->toBe(9900)
        ->and(DB::table('games')->find($gameId)->purchase_price_cents)->toBeNull();
});

test('"check now" without the price source key shows a message instead of calling the source', function () {
    priceItem(priceGame('Mafia: The Old Country'));

    $this->actingAs($this->user);
    Livewire::test('pages::prices.index')
        ->call('check')
        ->assertOk()
        ->assertSet('error', __('The IsThereAnyDeal key is missing.'));

    expect(Dashboard::priceSettings()->get()['lastCheckAt'])->toBeNull();
});

test('the shops screen lists the shops and switches them on and off', function () {
    priceShops();
    DB::table('shops')->where('id', 35)->update(['last_error' => 'HTTP 500 from the source']);

    $this->actingAs($this->user);
    Livewire::test('pages::prices.shops')
        ->assertSeeInOrder(['Steam', 'GOG', 'Eneba'])
        ->assertSee('HTTP 500 from the source')
        ->assertDontSee('AllYouPlay')
        ->set('showAll', true)
        ->assertSee('AllYouPlay')
        ->call('toggleShop', 61)
        ->call('toggleShop', 1000);

    expect(DB::table('shops')->where('id', 61)->value('enabled'))->toBe(0)
        ->and(DB::table('shops')->where('id', 1000)->value('enabled'))->toBe(1);
});

test('the shops screen saves the price settings and refuses a wrong discount', function () {
    priceShops();

    $this->actingAs($this->user);
    Livewire::test('pages::prices.shops')
        ->assertSet('interval', 6)
        ->assertSet('rule', 'pct')
        ->set('interval', 12)
        ->set('skipKeyshops', false)
        ->set('showEditions', true)
        ->set('cut', '45')
        ->set('rule', 'low')
        ->set('cut', '150')
        ->assertSet('cut', '45')
        ->assertSet('error', 'Rabat 1–99%');

    expect(Dashboard::priceSettings()->get())
        ->interval->toBe(12)
        ->rule->toBe('low')
        ->cut->toBe(45)
        ->skipKeyshops->toBeFalse()
        ->showEditions->toBeTrue();
});

test('an item waiting for a manual match can be marked as not available', function () {
    priceShops();
    $itemId = priceItem(priceGame('Layers of Fear'), [
        'match_state' => 'pending', 'itad_id' => null, 'itad_title' => null,
        'candidates' => json_encode([
            ['id' => 'a1', 'title' => 'Layers of Fear (2016)'],
            ['id' => 'b2', 'title' => 'Layers of Fear (2023)'],
        ]),
    ]);

    $this->actingAs($this->user);
    Livewire::test('pages::prices.shops')
        ->assertSee('Layers of Fear (2023)')
        ->call('markUnavailable', $itemId)
        ->assertDontSee('Layers of Fear (2023)');

    expect(DB::table('price_items')->find($itemId))->match_state->toBe('none')->candidates->toBeNull();
});
