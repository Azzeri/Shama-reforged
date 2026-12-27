<?php

namespace App\Movies;

use RuntimeException;

/**
 * The film database cannot be asked right now: no key, no connection or a refused request.
 * The message is meant for the screen.
 *
 * @author Mariusz Waloszczyk
 */
final class MovieSourceUnavailable extends RuntimeException
{
    public static function notConfigured(): self
    {
        return new self(__('The film database (TMDB) is not connected: TMDB_API_KEY is missing in .env.'));
    }

    public static function failed(?int $status = null): self
    {
        return new self($status === null
            ? __('The film database (TMDB) does not answer. Try again in a moment.')
            : __('The film database (TMDB) refused the request (code :code).', ['code' => $status]));
    }
}
