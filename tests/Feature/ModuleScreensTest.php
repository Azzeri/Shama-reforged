<?php

use App\Models\User;

/**
 * Tests for the Entertainment and Finance module shells: access and navigation.
 *
 * @author Mariusz Waloszczyk
 */
dataset('entertainment screens', [
    'library' => ['games.index'],
    'add game' => ['games.create'],
    'trophies' => ['trophies.index'],
    'recommendations' => ['recommendations.index'],
    'prices' => ['prices.index'],
    'shops' => ['prices.shops'],
    'data review' => ['data-review.index'],
    'quest journal' => ['quests.index'],
    'more' => ['entertainment.more'],
]);

test('an entertainment screen opens for a user with the module', function (string $route) {
    $user = User::factory()->create(['modules' => ['meals', 'entertainment']]);

    $this->actingAs($user)->get(route($route))->assertOk();
})->with('entertainment screens');

test('an entertainment screen sends a user without the module to the start screen', function (string $route) {
    $user = User::factory()->create(['modules' => ['meals']]);

    $this->actingAs($user)->get(route($route))->assertRedirect(route('home'));
})->with('entertainment screens');

test('savings open only for a user with the finance module', function () {
    $allowed = User::factory()->create(['modules' => ['finance']]);
    $refused = User::factory()->create(['modules' => ['meals', 'entertainment']]);

    $this->actingAs($allowed)->get(route('savings.index'))->assertOk();
    $this->actingAs($refused)->get(route('savings.index'))->assertRedirect(route('home'));
});

test('the hub links the opened modules to their first screens', function () {
    $user = User::factory()->create(['modules' => ['meals', 'entertainment', 'finance']]);

    $this->actingAs($user)->get(route('home'))
        ->assertOk()
        ->assertSee(route('games.index'))
        ->assertSee(route('savings.index'));
});

test('a game image is served only to a signed-in user with the module', function () {
    $dir = storage_path('framework/testing/dashboard-images');
    config(['dashboard.images_dir' => $dir]);
    File::ensureDirectoryExists($dir);
    File::put($dir.'/cover-test.jpg', 'image');

    $this->get(route('games.image', 'cover-test.jpg'))->assertRedirect(route('login'));

    $user = User::factory()->create(['modules' => ['entertainment']]);
    $this->actingAs($user)->get(route('games.image', 'cover-test.jpg'))->assertOk();
    $this->actingAs($user)->get(route('games.image', 'missing.jpg'))->assertNotFound();

    File::deleteDirectory($dir);
});
