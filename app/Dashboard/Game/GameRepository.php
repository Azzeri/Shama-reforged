<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

use App\Dashboard\Sql;
use PDO;

final readonly class GameRepository
{
    public function __construct(private PDO $pdo) {}

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM games WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->pdo->query('SELECT * FROM games')->fetchAll();
    }

    /** @param array<string, mixed> $row */
    public function insert(array $row): int
    {
        unset($row['id']);
        $cols = array_keys($row);
        $sql = sprintf(
            'INSERT INTO games (%s) VALUES (%s)',
            implode(', ', $cols),
            implode(', ', array_map(static fn (string $c): string => ':'.$c, $cols)),
        );
        $this->pdo->prepare($sql)->execute($row);

        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $row */
    public function update(int $id, array $row): void
    {
        unset($row['id']);
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($row)));
        $this->pdo->prepare("UPDATE games SET {$sets} WHERE id = :id")->execute($row + ['id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM games WHERE id = ?')->execute([$id]);
    }

    /** @return array<int, list<string>> gatunki per id gry */
    public function genresByGame(): array
    {
        $rows = $this->pdo->query(
            'SELECT gg.game_id, g.name FROM game_genres gg JOIN genres g ON g.id = gg.genre_id ORDER BY g.name',
        )->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['game_id']][] = $row['name'];
        }

        return $out;
    }

    /** @param list<string> $names nieznane gatunki trafiają na listę */
    public function setGenres(int $gameId, array $names): void
    {
        $this->pdo->prepare('DELETE FROM game_genres WHERE game_id = ?')->execute([$gameId]);
        $find = $this->pdo->prepare('SELECT id FROM genres WHERE name = ?');
        $link = $this->pdo->prepare(Sql::insertIgnore($this->pdo).' INTO game_genres (game_id, genre_id) VALUES (?, ?)');
        foreach ($names as $name) {
            $find->execute([$name]);
            $genreId = $find->fetchColumn();
            if ($genreId === false) {
                $genreId = (new GenreRepository($this->pdo))->add($name);
            }
            $link->execute([$gameId, $genreId]);
        }
    }
}
