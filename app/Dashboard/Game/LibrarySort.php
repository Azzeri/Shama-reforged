<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

/**
 * Stałe sortowanie biblioteki: wydane gry „Do sprawdzenia” na górze, potem Na oku, Normalny
 * (i statusy bez priorytetu), Kiedyś; w obrębie poziomu ostatnio zmienione (status) najpierw.
 */
final class LibrarySort
{
    /**
     * @param  list<array<string, mixed>>  $games  zaprezentowane gry (GamePresenter)
     * @return list<array<string, mixed>>
     */
    public static function sort(array $games, string $today): array
    {
        usort($games, static function (array $a, array $b) use ($today): int {
            return [self::released($a, $today), self::rank($a), $b['statusChangedAt'], $b['id']]
                <=> [self::released($b, $today), self::rank($b), $a['statusChangedAt'], $a['id']];
        });

        return $games;
    }

    private static function rank(array $game): int
    {
        return $game['priority'] === null ? Priority::Normal->rank() : Priority::from($game['priority'])->rank();
    }

    private static function released(array $game, string $today): int
    {
        $fresh = $game['status'] === Status::ToCheck->value
            && $game['releaseDate'] !== null
            && PartialDate::isPast($game['releaseDate'], $today);

        return $fresh ? 0 : 1;
    }
}
