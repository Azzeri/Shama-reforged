<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

use App\Dashboard\Igdb\IgdbClient;
use App\Dashboard\Sql;
use PDO;

/**
 * Podpowiedzi „kontynuacja gry…” z serii w bazie gier (IGDB collections): dla gry w kolejce poprzednią częścią jest
 * najpóźniej wydana wcześniejsza gra z tej samej serii, która też czeka w kolejce. Tylko te pary cokolwiek ukrywają;
 * resztę ustawia się ręcznie na stronie gry. Podpowiedź trzeba zatwierdzić – serie w IGDB bywają nieuporządkowane.
 */
final readonly class SequelSuggestions
{
    /** Gra główna i samodzielne rozszerzenie (bez remake'ów, remasterów, portów i edycji) */
    private const MAIN_TYPES = [0, 4];

    private const CHUNK = 400;

    public function __construct(private PDO $pdo, private IgdbClient $igdb) {}

    /** @return list<array{gameId: int, previousId: int, series: ?string}> */
    public function list(): array
    {
        $rows = $this->pdo->query(
            'SELECT id, igdb_id, status, sequel_of FROM games WHERE igdb_id IS NOT NULL ORDER BY id',
        )->fetchAll();
        $info = [];
        foreach (array_chunk(array_map(static fn (array $r): int => (int) $r['igdb_id'], $rows), self::CHUNK) as $chunk) {
            foreach ($this->igdb->query('games', sprintf(
                'fields collections,first_release_date,game_type,version_parent; where id = (%s); limit 500;',
                implode(',', $chunk),
            )) as $g) {
                $info[(int) $g['id']] = $g;
            }
        }
        $entries = [];
        foreach ($rows as $r) {
            $g = $info[(int) $r['igdb_id']] ?? null;
            if ($g === null || isset($g['version_parent']) || ! in_array($g['game_type'] ?? 0, self::MAIN_TYPES, true)) {
                continue;
            }
            $entries[] = [
                'id' => (int) $r['id'],
                'queued' => Status::from((string) $r['status'])->isQueued(),
                'linked' => $r['sequel_of'] !== null,
                'main' => ($g['game_type'] ?? 0) === 0,
                'date' => $g['first_release_date'] ?? null,
                'collections' => array_map('intval', $g['collections'] ?? []),
            ];
        }

        $rejected = [];
        foreach ($this->pdo->query('SELECT game_id, previous_id FROM sequel_suggestion_rejected') as $r) {
            $rejected[$r['game_id'].'-'.$r['previous_id']] = true;
        }
        $pairs = array_filter(
            self::match($entries),
            static fn (array $p): bool => ! isset($rejected[$p['gameId'].'-'.$p['previousId']]),
        );
        $names = $this->collectionNames(array_values(array_unique(array_column($pairs, 'collection'))));

        return array_values(array_map(static fn (array $p): array => [
            'gameId' => $p['gameId'],
            'previousId' => $p['previousId'],
            'series' => $names[$p['collection']] ?? null,
        ], $pairs));
    }

    public function reject(int $gameId, int $previousId): void
    {
        $this->pdo->prepare(
            Sql::insertIgnore($this->pdo).' INTO sequel_suggestion_rejected (game_id, previous_id)'
            .' SELECT a.id, b.id FROM games a JOIN games b ON b.id = ? WHERE a.id = ?',
        )->execute([$previousId, $gameId]);
    }

    /**
     * Samodzielne rozszerzenie może być kontynuacją, ale nie poprzednią częścią (Far Cry 6 nie kontynuuje Blood Dragon).
     *
     * @param  list<array{id: int, queued: bool, linked: bool, main: bool, date: ?int, collections: list<int>}>  $entries
     * @return list<array{gameId: int, previousId: int, collection: int}>
     */
    public static function match(array $entries): array
    {
        $out = [];
        foreach ($entries as $game) {
            if (! $game['queued'] || $game['linked'] || $game['date'] === null) {
                continue;
            }
            $best = null;
            foreach ($entries as $prev) {
                if (! $prev['queued'] || ! $prev['main'] || $prev['id'] === $game['id']
                    || $prev['date'] === null || $prev['date'] >= $game['date']) {
                    continue;
                }
                $shared = array_values(array_intersect($game['collections'], $prev['collections']));
                if ($shared !== [] && ($best === null || $prev['date'] > $best['date'])) {
                    $best = $prev + ['collection' => $shared[0]];
                }
            }
            if ($best !== null) {
                $out[] = ['gameId' => $game['id'], 'previousId' => $best['id'], 'collection' => $best['collection']];
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function collectionNames(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach ($this->igdb->query('collections', sprintf('fields name; where id = (%s); limit 500;', implode(',', $chunk))) as $c) {
                $out[(int) $c['id']] = (string) $c['name'];
            }
        }

        return $out;
    }
}
