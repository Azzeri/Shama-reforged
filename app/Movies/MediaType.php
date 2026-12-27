<?php

namespace App\Movies;

/**
 * What a title is. The values are the ones TMDB uses in its addresses and answers.
 *
 * @author Mariusz Waloszczyk
 */
enum MediaType: string
{
    case Movie = 'movie';
    case Series = 'tv';

    public function label(): string
    {
        return match ($this) {
            self::Movie => __('Film'),
            self::Series => __('TV series'),
        };
    }
}
