<?php

namespace App\Movies;

/**
 * Addresses of TMDB images. Posters and logos are not copied: the pages link to the TMDB image server.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Poster
{
    public const THUMB = 'w92';

    public const TILE = 'w342';

    public const CARD = 'w500';

    private const BASE = 'https://image.tmdb.org/t/p/';

    public static function url(?string $path, string $size = self::TILE): ?string
    {
        return $path === null || $path === '' ? null : self::BASE.$size.$path;
    }
}
