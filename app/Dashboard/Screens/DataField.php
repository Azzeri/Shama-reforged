<?php

declare(strict_types=1);

namespace App\Dashboard\Screens;

/**
 * Game data that comes from the game database; a released game without one of
 * them is listed as incomplete in the data review.
 *
 * @author Mariusz Waloszczyk
 */
enum DataField: string
{
    case Cover = 'okladka';
    case Developer = 'producent';
    case Publisher = 'wydawca';
    case Genre = 'gatunek';
    case Country = 'kraj';
    case ReleaseDate = 'premiera';
    case PlayTime = 'czas';
    case ReviewScore = 'ocena';

    public function label(): string
    {
        return match ($this) {
            self::Cover => __('Cover'),
            self::Developer => __('Developer'),
            self::Publisher => __('Publisher'),
            self::Genre => __('Genre'),
            self::Country => __('Country'),
            self::ReleaseDate => __('Release date'),
            self::PlayTime => __('Time to beat'),
            self::ReviewScore => __('Review score'),
        };
    }

    /**
     * @param  array<string, mixed>  $game
     */
    public function has(array $game): bool
    {
        return match ($this) {
            self::Cover => $game['coverUrl'] !== null,
            self::Developer => (string) $game['developer'] !== '',
            self::Publisher => (string) $game['publisher'] !== '',
            self::Genre => $game['genres'] !== [],
            self::Country => (string) $game['country'] !== '',
            self::ReleaseDate => (string) $game['releaseDate'] !== '',
            self::PlayTime => $game['hltbMain'] !== null
                || $game['hltbExtra'] !== null
                || $game['hltbComplete'] !== null,
            self::ReviewScore => $game['steamScore'] !== null || $game['criticScore'] !== null,
        };
    }
}
