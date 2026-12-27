<?php

namespace App\Http\Controllers;

use App\Dashboard\Dashboard;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves a game cover or artwork file to a signed-in user.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class GameImageController
{
    public function __invoke(string $name): BinaryFileResponse
    {
        $path = Dashboard::images()->path($name);
        abort_if($path === null, 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=31536000, immutable']);
    }
}
