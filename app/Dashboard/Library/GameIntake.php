<?php

declare(strict_types=1);

namespace App\Dashboard\Library;

use App\Dashboard\Dlc\DlcService;
use App\Dashboard\Game\GameRefresh;
use App\Dashboard\Game\GameService;
use App\Dashboard\Igdb\IgdbGames;
use App\Dashboard\Igdb\IgdbUnavailable;
use Illuminate\Support\Facades\DB;

/**
 * Adding a game to the library: looking it up in the game database and saving it together with
 * what the game database adds on its own (the DLC list, critic score and play times).
 *
 * @author Mariusz Waloszczyk
 */
final readonly class GameIntake
{
    public const string IGDB_ID = 'igdbId';

    public const string GAME_ID = 'gameId';

    /**
     * Constructor
     */
    public function __construct(
        private GameService $games,
        private IgdbGames $igdb,
        private DlcService $dlcs,
        private GameRefresh $refresh,
    ) {}

    /**
     * Search results from the game database; a game that is already in the library carries its id.
     *
     * @return list<array<string, mixed>>
     *
     * @throws IgdbUnavailable
     */
    public function search(string $query): array
    {
        $results = $this->igdb->search($query);
        if ($results === []) {
            return [];
        }
        $known = DB::table('games')->whereNotNull('igdb_id')->pluck('id', 'igdb_id')->all();

        return array_map(static function (array $result) use ($known): array {
            $gameId = $known[$result[self::IGDB_ID]] ?? null;

            return $result + [self::GAME_ID => $gameId === null ? null : (int) $gameId];
        }, $results);
    }

    /**
     * Saves a new game. For a game linked to the game database the DLC list and the scores are fetched
     * right away; a failure there does not undo the save – they can be fetched again from the game card.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): int
    {
        $id = $this->games->create($input);
        $igdbId = $input[self::IGDB_ID] ?? null;
        if ($igdbId !== null) {
            $this->fetchDlcs($id, (int) $igdbId);
            $this->fetchScores($id);
        }

        return $id;
    }

    private function fetchDlcs(int $id, int $igdbId): void
    {
        try {
            $title = (string) ($this->games->get($id)['title'] ?? '');
            $this->dlcs->syncFromIgdb($id, $title, $this->igdb->dlcs($igdbId));
        } catch (IgdbUnavailable $e) {
            report($e);
        }
    }

    private function fetchScores(int $id): void
    {
        try {
            $this->refresh->run([$id]);
        } catch (IgdbUnavailable $e) {
            report($e);
        }
    }
}
