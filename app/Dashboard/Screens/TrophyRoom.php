<?php

declare(strict_types=1);

namespace App\Dashboard\Screens;

use App\Dashboard\Game\Badge;
use App\Dashboard\Game\Completion;
use App\Dashboard\Game\Status;

/**
 * The trophies screen: games with a gold or silver badge and the cabinet of
 * completion cups (gold and silver sets of finished games), newest first.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class TrophyRoom
{
    /**
     * @param  list<array<string, mixed>>  $gold  games with the gold badge
     * @param  list<array<string, mixed>>  $silver  games with the silver badge
     * @param  list<array<string, mixed>>  $goldSets  finished games with the gold cup
     * @param  list<array<string, mixed>>  $silverSets  finished games with the silver cup
     */
    private function __construct(
        public array $gold,
        public array $silver,
        public array $goldSets,
        public array $silverSets,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $games  the library as the games service returns it
     */
    public static function of(array $games): self
    {
        $finished = array_filter(
            $games,
            static fn (array $game): bool => $game['status'] === Status::Finished->value
                && $game['completion'] !== null,
        );

        return new self(
            self::recent($games, 'badge', Badge::Gold->value),
            self::recent($games, 'badge', Badge::Silver->value),
            self::recent($finished, 'completion', Completion::Gold->value),
            self::recent($finished, 'completion', Completion::Silver->value),
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $games
     * @return list<array<string, mixed>>
     */
    private static function recent(array $games, string $key, string $value): array
    {
        $picked = array_values(array_filter($games, static fn (array $game): bool => $game[$key] === $value));
        usort($picked, static fn (array $a, array $b): int => strcmp(self::when($b), self::when($a)));

        return $picked;
    }

    /**
     * @param  array<string, mixed>  $game
     */
    private static function when(array $game): string
    {
        return (string) ($game['finishedAt'] ?? $game['statusChangedAt'] ?? '');
    }
}
