<?php

declare(strict_types=1);

namespace App\Dashboard\Screens;

/**
 * Game data whose change in the game database waits for my decision
 * (accept the new value or keep mine).
 *
 * @author Mariusz Waloszczyk
 */
enum ChangeField: string
{
    case Cover = 'cover';
    case Developer = 'developer';
    case Publisher = 'publisher';
    case Country = 'country';
    case Genres = 'genres';
    case ReleaseDate = 'releaseDate';

    public function label(): string
    {
        return match ($this) {
            self::Cover => __('Cover'),
            self::Developer => __('Developer'),
            self::Publisher => __('Publisher'),
            self::Country => __('Country'),
            self::Genres => __('Genres'),
            self::ReleaseDate => __('PC release date'),
        };
    }

    /** Name of a field as the refresh service knows it; an unknown one keeps the service's own label. */
    public static function labelOf(string $field, string $fallback): string
    {
        return self::tryFrom($field)?->label() ?? $fallback;
    }
}
