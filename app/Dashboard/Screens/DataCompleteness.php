<?php

declare(strict_types=1);

namespace App\Dashboard\Screens;

use App\Dashboard\Game\PartialDate;
use App\Dashboard\Game\Status;

/**
 * The "incomplete" part of the data review: how complete the game data and my
 * history are, and which released games still miss something.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class DataCompleteness
{
    /**
     * @param  list<array{field: DataField, have: int}>  $data  per field, among released games
     * @param  list<array{field: HistoryField, have: int, all: int}>  $history  per field, among owned games
     * @param  list<array{game: array<string, mixed>, missing: list<DataField>}>  $incomplete
     * @param  list<array{field: DataField, missing: int}>  $gaps  fields that are missing somewhere, biggest first
     */
    private function __construct(
        public int $released,
        public int $upcoming,
        public int $owned,
        public array $data,
        public array $history,
        public array $incomplete,
        public array $gaps,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $games  the library as the games service returns it
     */
    public static function of(array $games, string $today): self
    {
        $released = array_values(array_filter(
            $games,
            static fn (array $game): bool => ! self::unreleased($game, $today),
        ));
        $owned = array_values(array_filter($games, static fn (array $game): bool => self::isOwned($game)));
        $finished = array_values(array_filter(
            $owned,
            static fn (array $game): bool => $game['status'] === Status::Finished->value,
        ));

        $incomplete = [];
        foreach ($released as $game) {
            $missing = self::missing($game, $today);
            if ($missing !== []) {
                $incomplete[] = ['game' => $game, 'missing' => $missing];
            }
        }

        $data = [];
        $gaps = [];
        foreach (DataField::cases() as $field) {
            $have = count(array_filter($released, $field->has(...)));
            $data[] = ['field' => $field, 'have' => $have];
            if ($have < count($released)) {
                $gaps[] = ['field' => $field, 'missing' => count($released) - $have];
            }
        }
        usort($gaps, static fn (array $a, array $b): int => $b['missing'] <=> $a['missing']);

        $history = [];
        foreach (HistoryField::cases() as $field) {
            $base = $field->onlyFinished() ? $finished : $owned;
            $history[] = [
                'field' => $field,
                'have' => count(array_filter($base, $field->has(...))),
                'all' => count($base),
            ];
        }

        return new self(
            count($released),
            count($games) - count($released),
            count($owned),
            $data,
            $history,
            $incomplete,
            $gaps,
        );
    }

    /**
     * Data missing from the game database; games before their release are not counted.
     *
     * @param  array<string, mixed>  $game
     * @return list<DataField>
     */
    public static function missing(array $game, string $today): array
    {
        if (self::unreleased($game, $today)) {
            return [];
        }

        return array_values(array_filter(
            DataField::cases(),
            static fn (DataField $field): bool => ! $field->has($game),
        ));
    }

    /**
     * A game before its release – not everything is known about it yet. A partial date counts to the end of
     * its period ("2026" → until 31 December); without a date: a game I do not own.
     *
     * @param  array<string, mixed>  $game
     */
    public static function unreleased(array $game, string $today): bool
    {
        $date = (string) $game['releaseDate'];
        if ($date === '') {
            return ! self::isOwned($game);
        }

        return ! PartialDate::isPast($date, $today);
    }

    /**
     * @param  array<string, mixed>  $game
     */
    private static function isOwned(array $game): bool
    {
        return Status::from((string) $game['status'])->isOwned();
    }
}
