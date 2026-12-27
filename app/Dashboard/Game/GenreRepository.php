<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

use App\Dashboard\Sql;
use PDO;

final readonly class GenreRepository
{
    public function __construct(private PDO $pdo) {}

    /** @return list<string> */
    public function names(): array
    {
        return $this->pdo->query('SELECT name FROM genres ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }

    public function add(string $name): int
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 40) {
            throw new ValidationError('Nazwa gatunku musi mieć od 1 do 40 znaków');
        }
        $this->pdo->prepare(Sql::insertIgnore($this->pdo).' INTO genres (name) VALUES (?)')->execute([$name]);
        $stmt = $this->pdo->prepare('SELECT id FROM genres WHERE name = ?');
        $stmt->execute([$name]);

        return (int) $stmt->fetchColumn();
    }
}
