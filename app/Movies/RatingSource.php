<?php

namespace App\Movies;

use Illuminate\Support\Number;

/**
 * Outside sources of ratings shown on a title's card.
 *
 * @author Mariusz Waloszczyk
 */
enum RatingSource: string
{
    case Tmdb = 'tmdb';
    case Imdb = 'imdb';
    case RottenTomatoes = 'rotten_tomatoes';
    case Metacritic = 'metacritic';

    public function label(): string
    {
        return match ($this) {
            self::Tmdb => 'TMDB',
            self::Imdb => 'IMDb',
            self::RottenTomatoes => 'Rotten Tomatoes',
            self::Metacritic => 'Metacritic',
        };
    }

    /**
     * The rating the way its source writes it: out of ten, as a percentage or out of a hundred.
     */
    public function format(float|int $value): string
    {
        return match ($this) {
            self::Tmdb, self::Imdb => (string) Number::format((float) $value, 1, locale: app()->getLocale()),
            self::RottenTomatoes => ((int) $value).'%',
            self::Metacritic => (string) (int) $value,
        };
    }

    public function scale(): string
    {
        return match ($this) {
            self::Tmdb, self::Imdb => '/ 10',
            self::RottenTomatoes => '',
            self::Metacritic => '/ 100',
        };
    }
}
