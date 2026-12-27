<?php

declare(strict_types=1);

namespace App\Dashboard\Dlc;

use App\Dashboard\Game\PartialDate;
use App\Dashboard\Game\ValidationError;
use PDO;

/**
 * DLC gier: lista z bazy gier (nowe bez statusu – czekają na decyzję), ręczne dodawanie, ukrywanie.
 * DLC nie ma kompletu, odznaki, priorytetu ani znaczników.
 */
final readonly class DlcService
{
    public function __construct(private PDO $pdo) {}

    /** @return array<int, list<array<string, mixed>>> DLC per id gry */
    public function byGame(?int $gameId = null): array
    {
        $sql = 'SELECT * FROM dlcs'.($gameId !== null ? ' WHERE game_id = ?' : '')
            ." ORDER BY COALESCE(release_date, '9999'), id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($gameId !== null ? [$gameId] : []);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['game_id']][] = self::present($row);
        }

        return $out;
    }

    /** @return int|null id gry, do której należy DLC */
    public function gameOf(int $dlcId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT game_id FROM dlcs WHERE id = ?');
        $stmt->execute([$dlcId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /** @param array<string, mixed> $input */
    public function add(int $gameId, array $input): void
    {
        $columns = self::columns($input);
        if (($columns['title'] ?? null) === null) {
            throw new ValidationError('Podaj nazwę DLC');
        }
        $now = date('c');
        $row = $columns + ['game_id' => $gameId, 'created_at' => $now, 'updated_at' => $now];
        $cols = array_keys($row);
        $this->pdo->prepare(sprintf(
            'INSERT INTO dlcs (%s) VALUES (%s)',
            implode(', ', $cols),
            implode(', ', array_map(static fn (string $c): string => ':'.$c, $cols)),
        ))->execute($row);
    }

    /** @param array<string, mixed> $patch */
    public function update(int $dlcId, array $patch): void
    {
        $columns = self::columns($patch);
        if (array_key_exists('title', $columns) && $columns['title'] === null) {
            throw new ValidationError('Podaj nazwę DLC');
        }
        if ($columns === []) {
            return;
        }
        $columns['updated_at'] = date('c');
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($columns)));
        $this->pdo->prepare("UPDATE dlcs SET {$sets} WHERE id = :id")->execute($columns + ['id' => $dlcId]);
    }

    /** Usuwa tylko DLC dodane ręcznie – te z bazy gier się ukrywa */
    public function delete(int $dlcId): void
    {
        $this->pdo->prepare('DELETE FROM dlcs WHERE id = ? AND igdb_id IS NULL')->execute([$dlcId]);
    }

    /**
     * Lista z bazy gier: nowe DLC dochodzą bez statusu, w znanych aktualizuje się data premiery i obrazek.
     *
     * @param  list<array{igdbId: int, title: string, kind: ?string, imageUrl: ?string, releaseDate: ?string}>  $list
     * @return int liczba nowych DLC
     */
    public function syncFromIgdb(int $gameId, string $gameTitle, array $list): int
    {
        $known = $this->pdo->prepare('SELECT id FROM dlcs WHERE game_id = ? AND igdb_id = ?');
        $insert = $this->pdo->prepare(
            'INSERT INTO dlcs (game_id, igdb_id, title, kind, image_url, release_date, created_at, updated_at)'
            .' VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        );
        $refresh = $this->pdo->prepare('UPDATE dlcs SET release_date = ?, image_url = ?, kind = ? WHERE id = ?');
        $now = date('c');
        $added = 0;
        foreach ($list as $dlc) {
            $known->execute([$gameId, $dlc['igdbId']]);
            $id = $known->fetchColumn();
            if ($id === false) {
                $insert->execute([$gameId, $dlc['igdbId'], self::shortTitle($dlc['title'], $gameTitle), $dlc['kind'], $dlc['imageUrl'], $dlc['releaseDate'], $now, $now]);
                $added++;
            } else {
                $refresh->execute([$dlc['releaseDate'], $dlc['imageUrl'], $dlc['kind'], $id]);
            }
        }

        return $added;
    }

    /** „Elden Ring: Shadow of the Erdtree” → „Shadow of the Erdtree” (tytuł gry jest już obok) */
    public static function shortTitle(string $title, string $gameTitle): string
    {
        $pattern = '/^'.preg_quote($gameTitle, '/').'\s*(?::|-|–|—)\s*/iu';
        $short = trim((string) preg_replace($pattern, '', $title));

        return $short === '' ? $title : $short;
    }

    /** @return array<string, mixed> */
    private static function columns(array $input): array
    {
        $out = [];
        foreach ($input as $key => $value) {
            $text = is_scalar($value) ? trim((string) $value) : null;
            $text = $text === '' ? null : $text;
            match ($key) {
                'title' => $out['title'] = $text,
                'note' => $out['note'] = $text,
                'releaseDate' => $out['release_date'] = PartialDate::parse($text),
                'purchaseDate' => $out['purchase_date'] = PartialDate::parse($text),
                'purchasePrice' => $out['purchase_price_cents'] = self::cents($text),
                'hidden' => $out['hidden'] = $value ? 1 : 0,
                'status' => $out['status'] = $text === null ? null
                    : (DlcStatus::tryFrom($text)?->value ?? throw new ValidationError("Nieprawidłowy status DLC: {$text}")),
                default => null,
            };
        }

        return $out;
    }

    private static function cents(?string $text): ?int
    {
        if ($text === null) {
            return null;
        }
        $number = str_replace([' ', "\u{a0}", 'zł', ','], ['', '', '', '.'], $text);
        if (! is_numeric($number) || (float) $number < 0) {
            throw new ValidationError("Nieprawidłowa cena: {$text}");
        }

        return (int) round((float) $number * 100);
    }

    /** @return array<string, mixed> */
    private static function present(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'igdbId' => $row['igdb_id'] === null ? null : (int) $row['igdb_id'],
            'title' => $row['title'],
            'kind' => $row['kind'],
            'imageUrl' => $row['image_url'],
            'releaseDate' => $row['release_date'],
            'status' => $row['status'],
            'hidden' => (bool) $row['hidden'],
            'purchaseDate' => $row['purchase_date'],
            'purchasePrice' => $row['purchase_price_cents'] === null ? null : $row['purchase_price_cents'] / 100,
            'note' => $row['note'],
        ];
    }
}
