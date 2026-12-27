<?php

declare(strict_types=1);

namespace App\Dashboard\Screens;

use App\Dashboard\Dashboard;
use App\Dashboard\Game\Status;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Igdb\IgdbUnavailable;
use Illuminate\Support\Facades\Log;

/**
 * Puts a recommended game into the library as "to check": takes its data from the
 * game database, saves the game with its images and then, as after every link with
 * the game database, pulls its DLC list, critics' score and play times.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class RecommendedGame
{
    public const NOT_FOUND = 'The game was not found in the game database';

    /**
     * @return int id of the new game
     *
     * @throws IgdbUnavailable when the game database does not answer
     * @throws ValidationError when the game database does not know the game or its data cannot be saved
     */
    public static function add(int $igdbId): int
    {
        $details = Dashboard::igdb()->details($igdbId);
        if ($details === null) {
            throw new ValidationError(__(self::NOT_FOUND));
        }
        $id = Dashboard::games()->create(self::input($details));
        self::afterLinked($id, $igdbId, (string) $details['title']);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $details  game data as the game database client returns it
     * @return array<string, mixed> input for the games service
     */
    public static function input(array $details): array
    {
        return [
            'title' => $details['title'],
            'developer' => $details['developer'] ?? '',
            'publisher' => $details['publisher'] ?? '',
            'releaseDate' => $details['releaseDate'] ?? '',
            'country' => $details['country'] ?? '',
            'genres' => $details['genres'] ?? [],
            'igdbId' => $details['igdbId'],
            'steamAppId' => $details['steamAppId'] ?? null,
            'igdbSnapshot' => $details,
            'status' => Status::ToCheck->value,
            'coverSource' => $details['coverSource'] ?? null,
            'heroSource' => $details['heroSource'] ?? null,
        ];
    }

    /**
     * The game is already saved, so a failure here is only logged – the data comes with the next refresh.
     */
    private static function afterLinked(int $id, int $igdbId, string $title): void
    {
        foreach ([
            static fn () => Dashboard::dlcs()->syncFromIgdb($id, $title, Dashboard::igdb()->dlcs($igdbId)),
            static fn () => Dashboard::refresh()->run([$id]),
        ] as $step) {
            try {
                $step();
            } catch (IgdbUnavailable $e) {
                Log::warning('Game database data for a recommended game: '.$e->getMessage());
            }
        }
    }
}
