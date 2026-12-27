<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

use App\Dashboard\Dlc\DlcService;
use App\Dashboard\Igdb\IgdbGames;
use PDO;

/**
 * Ponowne pobranie danych z bazy gier.
 * - Dane zmienne (ocena krytyków, czasy przejścia, data premiery gry przed premierą) nadpisują się same.
 * - Dane stałe (okładka, producent, wydawca, kraj, gatunki, data premiery gry, która wyszła): puste pola się uzupełniają,
 *   a różnice trafiają do „Nieaktualne” (tabela api_changes). Odrzucona wartość nie wraca, dopóki baza gier jej nie zmieni.
 */
final readonly class GameRefresh
{
    public const FIELDS = [
        'cover' => 'Okładka', 'developer' => 'Producent', 'publisher' => 'Wydawca', 'country' => 'Kraj',
        'genres' => 'Gatunki', 'releaseDate' => 'Data premiery na PC',
    ];

    private const CHUNK = 100;

    public function __construct(private PDO $pdo, private GameService $games, private IgdbGames $igdb, private DlcService $dlcs) {}

    /**
     * @param  list<int>|null  $gameIds  null = wszystkie gry powiązane z bazą gier
     * @return array{games: int, filled: int, changes: int}
     */
    public function run(?array $gameIds = null, bool $withDlcs = false, ?callable $progress = null): array
    {
        $sql = 'SELECT id, igdb_id FROM games WHERE igdb_id IS NOT NULL';
        $rows = $this->pdo->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
        if ($gameIds !== null) {
            $rows = array_intersect_key($rows, array_flip($gameIds));
        }
        $stats = ['games' => 0, 'filled' => 0, 'changes' => 0];
        foreach (array_chunk($rows, self::CHUNK, true) as $chunk) {
            $details = $this->igdb->detailsMany(array_values(array_map('intval', $chunk)));
            foreach ($chunk as $gameId => $igdbId) {
                if (isset($details[(int) $igdbId])) {
                    $this->apply((int) $gameId, $details[(int) $igdbId], $stats);
                }
                if ($withDlcs) {
                    $this->dlcs->syncFromIgdb((int) $gameId, (string) $this->games->get((int) $gameId)['title'], $this->igdb->dlcs((int) $igdbId));
                }
                $stats['games']++;
                $progress !== null && $progress($stats['games'], count($rows));
            }
        }

        return $stats;
    }

    /** @return list<array<string, mixed>> zmiany do przejrzenia */
    public function pending(): array
    {
        $rows = $this->pdo->query(
            'SELECT c.game_id, c.field, c.api_value, c.detected_at FROM api_changes c WHERE c.rejected = 0 ORDER BY c.detected_at DESC',
        )->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $game = $this->games->get((int) $r['game_id']);
            if ($game === null) {
                continue;
            }
            $out[] = [
                'gameId' => (int) $r['game_id'],
                'field' => $r['field'],
                'label' => self::FIELDS[$r['field']] ?? $r['field'],
                'mine' => $r['field'] === 'cover' ? $game['coverUrl'] : $game[$r['field']],
                'api' => json_decode((string) $r['api_value'], true),
                'detectedAt' => $r['detected_at'],
            ];
        }

        return $out;
    }

    public function accept(int $gameId, string $field): bool
    {
        $value = $this->changeValue($gameId, $field, false);
        if ($value === false) {
            return false;
        }
        $this->games->update($gameId, $this->patch($field, $value));
        $this->snapshot($gameId, $field, $value);
        $this->pdo->prepare('DELETE FROM api_changes WHERE game_id = ? AND field = ?')->execute([$gameId, $field]);

        return true;
    }

    public function reject(int $gameId, string $field): bool
    {
        if ($this->changeValue($gameId, $field, false) === false) {
            return false;
        }
        $this->pdo->prepare('UPDATE api_changes SET rejected = 1 WHERE game_id = ? AND field = ?')->execute([$gameId, $field]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $api
     * @param  array{games: int, filled: int, changes: int}  $stats
     */
    private function apply(int $gameId, array $api, array &$stats): void
    {
        $game = $this->games->get($gameId);
        $snapshot = json_decode((string) $this->pdo->query("SELECT api_snapshot FROM games WHERE id = {$gameId}")->fetchColumn(), true) ?: [];
        $patch = array_filter([
            'criticScore' => $api['criticScore'],
            'hltbMain' => $api['timeMain'],
            'hltbExtra' => $api['timeExtra'],
            'hltbComplete' => $api['timeComplete'],
        ], static fn (mixed $v): bool => $v !== null);
        if (($api['releaseDate'] ?? null) !== null && ! PartialDate::isPast((string) ($game['releaseDate'] ?? '9999'), date('Y-m-d'))) {
            $patch['releaseDate'] = $api['releaseDate'];
        }

        $current = [
            'cover' => $snapshot['coverSource'] ?? ($game['coverUrl'] !== null ? '?' : null),
            'developer' => $game['developer'],
            'publisher' => $game['publisher'],
            'country' => $game['country'],
            'genres' => $game['genres'],
            'releaseDate' => $game['releaseDate'],
        ];
        $incoming = [
            'cover' => $api['coverSource'], 'developer' => $api['developer'], 'publisher' => $api['publisher'],
            'country' => $api['country'], 'genres' => $api['genres'], 'releaseDate' => $api['releaseDate'],
        ];
        foreach ($incoming as $field => $value) {
            if ($value === null || $value === [] || isset($patch[$field])) {
                continue;
            }
            $mine = $current[$field];
            if ($mine === null || $mine === [] || $mine === '') {
                $patch += $this->patch($field, $value);
                $this->snapshot($gameId, $field, $value);
                $stats['filled']++;
            } elseif (self::same($mine, $value) || ($field === 'cover' && $mine === '?')) {
                $this->pdo->prepare('DELETE FROM api_changes WHERE game_id = ? AND field = ?')->execute([$gameId, $field]);
            } else {
                $stats['changes'] += $this->record($gameId, $field, $value);
            }
        }
        if ($patch !== []) {
            $this->games->update($gameId, $patch);
        }
    }

    /** @return int 1, gdy zmiana jest nowa */
    private function record(int $gameId, string $field, mixed $value): int
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE);
        $stmt = $this->pdo->prepare('SELECT api_value FROM api_changes WHERE game_id = ? AND field = ?');
        $stmt->execute([$gameId, $field]);
        $known = $stmt->fetchColumn();
        if ($known === $json) {
            return 0;
        }
        $this->pdo->prepare(
            'REPLACE INTO api_changes (game_id, field, api_value, rejected, detected_at) VALUES (?, ?, ?, 0, ?)',
        )->execute([$gameId, $field, $json, date('c')]);

        return 1;
    }

    private function changeValue(int $gameId, string $field, bool $rejected): mixed
    {
        $stmt = $this->pdo->prepare('SELECT api_value FROM api_changes WHERE game_id = ? AND field = ? AND rejected = ?');
        $stmt->execute([$gameId, $field, $rejected ? 1 : 0]);
        $json = $stmt->fetchColumn();

        return $json === false ? false : json_decode((string) $json, true);
    }

    /** @return array<string, mixed> */
    private function patch(string $field, mixed $value): array
    {
        return $field === 'cover' ? ['coverSource' => $value] : [$field => $value];
    }

    /** Zapamiętuje przyjętą wartość z bazy gier (okładkę porównujemy z adresem z bazy, nie z plikiem) */
    private function snapshot(int $gameId, string $field, mixed $value): void
    {
        $stmt = $this->pdo->prepare('SELECT api_snapshot FROM games WHERE id = ?');
        $stmt->execute([$gameId]);
        $snapshot = json_decode((string) $stmt->fetchColumn(), true) ?: [];
        $snapshot[$field === 'cover' ? 'coverSource' : $field] = $value;
        $this->pdo->prepare('UPDATE games SET api_snapshot = ? WHERE id = ?')
            ->execute([json_encode($snapshot, JSON_UNESCAPED_UNICODE), $gameId]);
    }

    private static function same(mixed $mine, mixed $api): bool
    {
        if (is_array($mine) && is_array($api)) {
            sort($mine);
            sort($api);

            return $mine === $api;
        }

        return mb_strtolower(trim((string) $mine)) === mb_strtolower(trim((string) $api));
    }
}
