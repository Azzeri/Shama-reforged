<?php

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

const SAVINGS_PAGE = 'pages::savings.index';

beforeEach(function () {
    app()->setLocale('pl');
    Carbon::setTestNow(Carbon::parse('2026-12-27 10:00'));
    $this->actingAs(User::factory()->create(['modules' => ['meals', 'entertainment', 'finance']]));
});

afterEach(fn () => Carbon::setTestNow());

function savingsGoal(string $id, string $name, int $zloty, string $date, int $position = 0): void
{
    DB::table('savings_goals')->insert([
        'id' => $id, 'name' => $name, 'target_cents' => $zloty * 100, 'target_date' => $date, 'position' => $position,
    ]);
}

/**
 * An amount as the screen writes it: non-breaking spaces between thousands and before the currency.
 */
function zl(string $amount): string
{
    return str_replace(' ', "\u{a0}", $amount.' zł');
}

function savingsEntry(string $date, int $zloty, string $note = ''): void
{
    DB::table('savings_entries')->insert(['date' => $date, 'balance_cents' => $zloty * 100, 'note' => $note]);
}

test('the savings page shows the goal status, tiles, simulations, chart and history', function () {
    savingsGoal('g_std', 'Standardowa', 300000, '2028-05-10');
    savingsGoal('g_more', 'Więcej w tym czasie', 350000, '2028-05-10', 1);
    savingsEntry('2026-10-12', 160000, 'start');
    savingsEntry('2026-11-12', 168500);
    savingsEntry('2026-12-11', 177160, 'premia');

    $this->get(route('savings.index'))
        ->assertOk()
        ->assertSeeInOrder([
            'Oszczędności', 'Standardowa', 'Na dobrej drodze', 'Przy obecnym tempie 10 maja 2028 będzie',
        ])
        ->assertSeeInOrder(['Trzeba odkładać miesięcznie', 'pozostało wypłat: 17 (najbliższa 10 stycznia 2027)'])
        ->assertSeeInOrder([
            'Odkładasz średnio', zl('8580'), 'Saldo', zl('177 160'), '59,1% celu', 'Brakuje do celu', zl('122 840'),
        ])
        ->assertSeeInOrder(['Symulacje', 'Więcej w tym czasie', 'za wolno'])
        ->assertSee('Saldo a plan')
        ->assertSee('<polyline', false)
        ->assertSee('cel '.zl('300 000'))
        ->assertSeeInOrder(['Historia', '11 grudnia 2026', 'premia', '+'.zl('8660'), '12 października 2026', 'start']);
});

test('the savings page asks for the first simulation when there is none', function () {
    $this->get(route('savings.index'))
        ->assertOk()
        ->assertSee('Dodaj pierwszą symulację celu')
        ->assertSee('Brak wpisów. Zacznij od wpisania obecnego salda.')
        ->assertDontSee('Saldo a plan');
});

test('a user without the finance module is sent back to the hub', function () {
    $this->actingAs(User::factory()->create(['modules' => ['meals']]))
        ->get(route('savings.index'))
        ->assertRedirect(route('home'));
});

test('a balance entry is added, replaced for the same date and deleted', function () {
    $page = Livewire::test(SAVINGS_PAGE)
        ->assertSet('entryDate', '2026-12-27')
        ->set('entryBalance', '25 000')
        ->set('entryNote', 'po przelewie')
        ->call('saveEntry')
        ->assertHasNoErrors()
        ->assertSet('entryBalance', '')
        ->assertSee('po przelewie');

    expect(DB::table('savings_entries')->where('date', '2026-12-27')->value('balance_cents'))->toEqual(2500000);

    $page->set('entryBalance', '25000,50')->call('saveEntry')->assertHasNoErrors();

    expect(DB::table('savings_entries')->count())->toBe(1)
        ->and(DB::table('savings_entries')->value('balance_cents'))->toEqual(2500050);

    $page->call('deleteEntry', '2026-12-27')->assertSee('Brak wpisów');

    expect(DB::table('savings_entries')->count())->toBe(0);
});

test('a wrong balance or a future date shows the message of the service next to the form', function () {
    Livewire::test(SAVINGS_PAGE)
        ->set('entryBalance', 'dużo')
        ->call('saveEntry')
        ->assertHasErrors('entry')
        ->assertSee('Podaj saldo jako kwotę, np. 25 000 albo 25000,50')
        ->set('entryBalance', '100')
        ->set('entryDate', '2026-12-28')
        ->call('saveEntry')
        ->assertSee('Podaj datę nie późniejszą niż dzisiaj');

    expect(DB::table('savings_entries')->count())->toBe(0);
});

test('a simulation is added, edited, saved as new and deleted', function () {
    $page = Livewire::test(SAVINGS_PAGE)
        ->call('openGoal')
        ->assertSee('Nowa symulacja')
        ->set('goalName', 'Mieszkanie')
        ->set('goalAmount', '300 000')
        ->set('goalDate', '2028-05-10')
        ->call('saveGoal')
        ->assertHasNoErrors()
        ->assertSet('goalSheetOpen', false)
        ->assertSee('Mieszkanie');

    $id = DB::table('savings_goals')->value('id');
    expect(DB::table('savings_goals')->value('target_cents'))->toEqual(30000000);
    $page->assertSet('selectedId', $id);

    $page->call('openGoal', $id)
        ->assertSet('goalAmount', '300000,00')
        ->set('goalName', 'Dom')
        ->call('saveGoal')
        ->assertHasNoErrors();

    expect(DB::table('savings_goals')->value('name'))->toBe('Dom');

    $page->call('openGoal', $id)
        ->assertSee('Ostatniej symulacji nie można usunąć')
        ->set('goalName', 'Dom większy')
        ->set('goalAmount', '400000')
        ->call('saveGoalAsNew')
        ->assertHasNoErrors();

    expect(DB::table('savings_goals')->orderBy('position')->pluck('name')->all())->toBe(['Dom', 'Dom większy']);

    $page->call('openGoal', $id)->call('deleteGoal')->assertHasNoErrors()->assertSet('goalSheetOpen', false);

    expect(DB::table('savings_goals')->pluck('name')->all())->toBe(['Dom większy']);

    $page->call('openGoal', DB::table('savings_goals')->value('id'))
        ->call('deleteGoal')
        ->assertHasErrors('goal')
        ->assertSee('Ostatniej symulacji nie można usunąć');

    expect(DB::table('savings_goals')->count())->toBe(1);
});

test('a simulation without a proper amount is refused with the message of the service', function () {
    Livewire::test(SAVINGS_PAGE)
        ->call('openGoal')
        ->set('goalName', 'Mieszkanie')
        ->set('goalAmount', '0')
        ->set('goalDate', '2028-05-10')
        ->call('saveGoal')
        ->assertHasErrors('goal')
        ->assertSet('goalSheetOpen', true)
        ->assertSee('Podaj kwotę celu większą od zera');

    expect(DB::table('savings_goals')->count())->toBe(0);
});

test('simulations are reordered and the chosen one drives the banner', function () {
    savingsGoal('g_a', 'Pierwsza', 100000, '2028-05-10');
    savingsGoal('g_b', 'Druga', 1000, '2028-05-10', 1);
    savingsEntry('2026-12-11', 5000);

    Livewire::test(SAVINGS_PAGE)
        ->assertSee('Za mało danych do oceny tempa')
        ->call('selectGoal', 'g_b')
        ->assertSee('Cel osiągnięty')
        ->call('moveGoal', 'g_b', -1)
        ->call('moveGoal', 'g_b', -1);

    expect(DB::table('savings_goals')->orderBy('position')->pluck('id')->all())->toBe(['g_b', 'g_a']);
});

test('the payday is saved and a day outside 1–28 is refused', function () {
    $page = Livewire::test(SAVINGS_PAGE)
        ->assertSet('paydayDay', '10')
        ->set('paydayDay', '15')
        ->call('savePayday')
        ->assertHasNoErrors();

    expect(DB::table('dashboard_settings')->where('name', 'savings_payday')->value('value'))->toBe('15');

    $page->set('paydayDay', '31')
        ->call('savePayday')
        ->assertHasErrors('payday')
        ->assertSee('Dzień wypłaty musi być liczbą od 1 do 28');

    expect(DB::table('dashboard_settings')->where('name', 'savings_payday')->value('value'))->toBe('15');
});
