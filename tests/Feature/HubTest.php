<?php

use App\Enums\Module;
use App\Models\Meal;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    app()->setLocale('pl');
    Carbon::setTestNow(Carbon::parse('2026-12-27 10:00'));
});

afterEach(fn () => Carbon::setTestNow());

test('the hub greets the user and shows today\'s meals, the shopping count and the modules', function () {
    $user = User::factory()->create(['name' => 'Ania']);
    $meal = Meal::query()->create(['type' => 'dinner', 'date' => '2026-12-27']);
    $meal->recipes()->attach(Recipe::query()->create(['name' => 'Leniwe z jagodami']));

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Dzień dobry, Ania')
        ->assertSee('Niedziela, 27 grudnia')
        ->assertSeeInOrder(['Dziś', 'Obiad', 'Leniwe z jagodami', 'Wszystko kupione', 'Moduły', 'Posiłki'])
        ->assertDontSee('Wkrótce');
});

test('the hub says so when nothing is planned for today', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Na dziś nic nie zaplanowano');
});

test('planned modules show as coming soon only to a user who has them', function () {
    $user = User::factory()->create();
    $user->forceFill(['modules' => [Module::Meals->value, Module::Finance->value]])->save();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertSeeInOrder(['Posiłki', 'Finanse', 'Wkrótce'])
        ->assertDontSee('Rozrywka');
});

test('a user without the meals module sees no meal data and is sent back to the hub', function () {
    $user = User::factory()->create();
    $user->forceFill(['modules' => []])->save();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertDontSee('Dziś')
        ->assertDontSee('Posiłki');

    $this->actingAs($user)->get(route('meals.index'))->assertRedirect(route('home'));
    $this->actingAs($user)->get(route('shopping-list.index'))->assertRedirect(route('home'));
});

test('a new account starts with the meals module', function () {
    $user = User::factory()->create();

    expect($user->fresh()->hasModule(Module::Meals))->toBeTrue()
        ->and($user->fresh()->hasModule(Module::Finance))->toBeFalse();
});

test('the access command sets the modules of a user', function () {
    $user = User::factory()->create();

    $this->artisan('user:modules', ['email' => $user->email, '--all' => true])->assertSuccessful();
    expect($user->fresh()->modules)->toBe(array_column(Module::cases(), 'value'));

    $this->artisan('user:modules', ['email' => $user->email, 'modules' => ['meals']])->assertSuccessful();
    expect($user->fresh()->modules)->toBe(['meals']);

    $this->artisan('user:modules', ['email' => $user->email, 'modules' => ['nope']])->assertFailed();
    $this->artisan('user:modules', ['email' => 'missing@example.com', '--all' => true])->assertFailed();
});
