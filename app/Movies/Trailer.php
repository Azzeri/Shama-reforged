<?php

namespace App\Movies;

/**
 * Link to a title's trailer on YouTube: the video itself when its key is known, otherwise
 * a search for the trailer.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Trailer
{
    private const WATCH_URL = 'https://www.youtube.com/watch?v=';

    private const SEARCH_URL = 'https://www.youtube.com/results?search_query=';

    public static function url(?string $key, string $title, ?int $year): string
    {
        if ($key !== null && $key !== '') {
            return self::WATCH_URL.rawurlencode($key);
        }

        return self::SEARCH_URL.rawurlencode(trim($title.' '.$year).' '.__('trailer'));
    }
}
