<?php

declare(strict_types=1);

namespace App\Dashboard\Screens;

use App\Dashboard\Dashboard;
use App\Dashboard\Game\Status;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Igdb\IgdbUnavailable;
use Illuminate\Support\Facades\Log;
use PDO;

/**
 * Puts a recommended game into the library as "to check". The game is saved at once from
 * what the recommendation itself holds, so a tap never waits for the game database; the
 * rest (publisher, country, images, Steam link, the snapshot for later comparisons, then
 * the DLC list, critics' score and play times, as after every link with the game database)
 * is read afterwards by complete(). Until then the game has no snapshot, which is how a
 * game still waiting for its data is told.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class RecommendedGame
{
    public const NOT_FOUND = 'The game was not found in the game database';

    private const PENDING = 'SELECT id, igdb_id FROM games WHERE igdb_id IS NOT NULL AND api_snapshot IS NULL';

    /**
     * Saves the game from the data of its recommendation, without asking the game database.
     *
     * @param  array<string, mixed>  $recommendation  as the recommendations service lists it
     * @return int id of the new game
     *
     * @throws ValidationError when the data cannot be saved
     */
    public static function addSuggested(array $recommendation): int
    {
        return Dashboard::games()->create([
            'title' => $recommendation['title'],
            'developer' => $recommendation['developer'] ?? '',
            'releaseDate' => $recommendation['releaseDate'] ?? '',
            'genres' => $recommendation['genres'] ?? [],
            'igdbId' => $recommendation['igdbId'],
            'status' => Status::ToCheck->value,
        ]);
    }

    /**
     * Reads the rest of the data of a game added from a recommendation; a game that has it is
     * left alone. A failure is only logged: the game stays as it is and is tried again by the
     * daily job or when its card opens.
     *
     * @return bool whether the game has its data now
     */
    public static function complete(int $gameId): bool
    {
        $statement = Dashboard::pdo()->prepare(self::PENDING.' AND id = ?');
        $statement->execute([$gameId]);
        $igdbId = $statement->fetchColumn(1);
        if ($igdbId === false) {
            return true;
        }

        try {
            $details = Dashboard::igdb()->details((int) $igdbId);
            if ($details === null) {
                throw new ValidationError(__(self::NOT_FOUND));
            }
            $input = self::input($details);
            unset($input['status']);
            Dashboard::games()->update($gameId, $input);
        } catch (IgdbUnavailable|ValidationError $e) {
            Log::warning('Game database data for a recommended game: '.$e->getMessage());

            return false;
        }
        self::afterLinked($gameId, (int) $igdbId, (string) $details['title']);

        return true;
    }

    /**
     * Completes every game still waiting for its data.
     *
     * @return int how many games got their data
     */
    public static function completePending(): int
    {
        $statement = Dashboard::pdo()->prepare(self::PENDING);
        $statement->execute();
        $ids = $statement->fetchAll(PDO::FETCH_COLUMN);

        return count(array_filter(array_map(static fn (mixed $id): bool => self::complete((int) $id), $ids)));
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
