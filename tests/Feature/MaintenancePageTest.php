<?php

use App\Console\Commands\WriteMaintenancePage;

test('the maintenance page is written as static HTML for nginx, in Polish and refreshing itself', function () {
    app()->setLocale('pl');
    $path = storage_path('app/tmp/'.WriteMaintenancePage::DEFAULT_FILE);
    @mkdir(dirname($path), 0777, true);

    $this->artisan('maintenance:page', ['--path' => $path])->assertSuccessful();

    expect(file_get_contents($path))
        ->toContain('Przerwa techniczna')
        ->toContain('Aktualizujemy aplikację')
        ->toContain('http-equiv="refresh"')
        ->not->toContain('/build/');

    unlink($path);
});

test('a 503 shows the maintenance page instead of the bare framework one', function () {
    app()->setLocale('pl');
    $this->app->maintenanceMode()->activate([]);

    $this->get('/login')->assertStatus(503)->assertSee('Przerwa techniczna');

    $this->app->maintenanceMode()->deactivate();
});
