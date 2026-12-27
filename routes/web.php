<?php

use App\Http\Controllers\GameImageController;
use App\Http\Controllers\LiveSyncController;
use App\Http\Controllers\PushSubscriptionController;
use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::hub.index')->middleware(['auth', 'verified'])->name('home');

Route::middleware(['auth', 'verified', 'module:meals'])->group(function () {
    Route::livewire('/recipes', 'pages::recipe.index')->name('recipes.index');
    Route::livewire('/recipes/create', 'pages::recipe.create')->name('recipes.create');
    Route::livewire('/recipes/to-fill-in', 'pages::recipe.incomplete')->name('recipes.incomplete');
    Route::livewire('/recipes/{recipe}', 'pages::recipe.show')->name('recipes.show');
    Route::livewire('/recipes/{recipe}/edit', 'pages::recipe.edit')->name('recipes.edit');

    Route::livewire('/ingredients', 'pages::ingredient.index')->name('ingredients.index');
    Route::livewire('/meals', 'pages::meal.index')->name('meals.index');
    Route::livewire('/meals/review', 'pages::meal.review')->name('meals.review');
    Route::livewire('/meals/day/{date}/edit', 'pages::meal.day-edit')->name('meals.day.edit');
    // The read-only day view is gone — old links land in the day editor.
    Route::get('/meals/day/{date}', fn (string $date) => redirect()->route('meals.day.edit', $date))->name('meals.day');

    Route::livewire('/shopping-list', 'pages::shopping-list.index')->name('shopping-list.index');
    Route::livewire('/shopping-list/lists/{customList}', 'pages::shopping-list.custom-list')->name('shopping-list.custom');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    // Tiny "has anything changed?" endpoint for screens shared by both phones.
    Route::get('/sync/{scope}/{id?}', LiveSyncController::class)
        ->whereNumber('id')
        ->name('live-sync');
});

Route::middleware(['auth', 'verified', 'module:entertainment'])->prefix('rozrywka')->group(function () {
    Route::redirect('/', '/rozrywka/gry');
    Route::livewire('/gry', 'pages::games.index')->name('games.index');
    Route::livewire('/gry/dodaj', 'pages::games.create')->name('games.create');
    Route::livewire('/gry/{game}', 'pages::games.show')->whereNumber('game')->name('games.show');
    Route::livewire('/trofea', 'pages::trophies.index')->name('trophies.index');
    Route::livewire('/rekomendacje', 'pages::recommendations.index')->name('recommendations.index');
    Route::livewire('/ceny', 'pages::prices.index')->name('prices.index');
    Route::livewire('/ceny/sklepy', 'pages::prices.shops')->name('prices.shops');
    Route::livewire('/przeglad', 'pages::data-review.index')->name('data-review.index');
    Route::livewire('/quest-journal', 'pages::quests.index')->name('quests.index');
    Route::livewire('/wiecej', 'pages::entertainment.more')->name('entertainment.more');
    Route::livewire('/filmy', 'pages::movies.index')->name('movies.index');
    Route::livewire('/filmy/dodaj', 'pages::movies.create')->name('movies.create');
    Route::livewire('/filmy/rekomendacje', 'pages::movies.recommendations')->name('movies.recommendations');
    Route::livewire('/filmy/serwisy', 'pages::movies.services')->name('movies.services');
    Route::livewire('/filmy/{movie}', 'pages::movies.show')->whereNumber('movie')->name('movies.show');
    Route::get('/obrazy/{name}', GameImageController::class)->name('games.image');
});

Route::middleware(['auth', 'verified', 'module:finance'])->prefix('finanse')->group(function () {
    Route::redirect('/', '/finanse/oszczednosci');
    Route::livewire('/oszczednosci', 'pages::savings.index')->name('savings.index');
});

Route::middleware(['auth', 'verified', 'module:genealogy'])->prefix('genealogia')->group(function () {
    Route::redirect('/', '/genealogia/drzewo');
    Route::livewire('/drzewo', 'pages::genealogy.index')->name('genealogy.index');
    Route::livewire('/osoby', 'pages::genealogy.people')->name('genealogy.people');
    Route::livewire('/osoby/dodaj', 'pages::genealogy.form')->name('genealogy.create');
    Route::livewire('/osoby/{person}', 'pages::genealogy.person')->whereNumber('person')->name('genealogy.person');
    Route::livewire('/osoby/{person}/edycja', 'pages::genealogy.form')->whereNumber('person')->name('genealogy.edit');
});

require __DIR__.'/settings.php';
