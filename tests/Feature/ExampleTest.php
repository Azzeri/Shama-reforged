<?php

use App\Models\User;

test('the home page sends guests to the login screen', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});

test('the home page shows the hub to signed-in users', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk();
});
