<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

use App\Dashboard\Dlc\DlcService;
use App\Dashboard\Sql;
use PDO;

final readonly class GameService
{
    private GameRepository $games;

    public function __construct(private PDO $pdo, private ImageStore $images)
    {
        $this->games = new GameRepository($pdo);
    }

    /** @return list<array<string, mixed>> */
    public function library(string $today): array
    {
        $genres = $this->games->genresByGame();
        $dlcs = (new DlcService($this->pdo))->byGame();
        $list = array_map(
            static fn (array $row): array => GamePresenter::present($row, $genres[(int) $row['id']] ?? [], $dlcs[(int) $row['id']] ?? []),
            $this->games->all(),
        );

        return LibrarySort::sort($list, $today);
    }

    /** @return array<string, mixed>|null */
    public function get(int $id): ?array
    {
        $row = $this->games->find($id);

        return $row === null ? null : GamePresenter::present(
            $row,
            $this->games->genresByGame()[$id] ?? [],
            (new DlcService($this->pdo))->byGame($id)[$id] ?? [],
        );
    }

    /** @param array<string, mixed> $input */
    public function create(array $input): int
    {
        $columns = GameInput::columns($input);
        if (($columns['title'] ?? null) === null) {
            throw new ValidationError('Tytuł jest wymagany');
        }
        if (($columns['status'] ?? null) === null) {
            throw new ValidationError('Status jest wymagany');
        }
        $this->checkSequel(null, $columns['sequel_of'] ?? null);
        $row = GameRules::apply(null, $columns, date('c'));

        $id = $this->transaction(function () use ($row, $input): int {
            $id = $this->games->insert($row);
            $this->games->setGenres($id, self::genreNames($input['genres'] ?? []));

            return $id;
        });
        $this->imagesFromSources($id, $input);

        return $id;
    }

    /** @param array<string, mixed> $patch */
    public function update(int $id, array $patch): bool
    {
        $before = $this->games->find($id);
        if ($before === null) {
            return false;
        }
        $columns = GameInput::columns($patch);
        $this->checkSequel($id, $columns['sequel_of'] ?? null);
        $after = GameRules::apply($before, array_merge($before, $columns), date('c'));
        $this->transaction(function () use ($id, $after, $patch): void {
            $this->games->update($id, $after);
            if (array_key_exists('genres', $patch)) {
                $this->games->setGenres($id, self::genreNames($patch['genres']));
            }
        });
        $this->imagesFromSources($id, $patch);

        return true;
    }

    public function delete(int $id): bool
    {
        $row = $this->games->find($id);
        if ($row === null) {
            return false;
        }
        $this->games->delete($id);
        $this->images->remove($row['cover_image']);
        $this->images->remove($row['hero_image']);

        return true;
    }

    /** @param 'cover'|'hero' $kind */
    public function setImage(int $id, string $kind, ?string $tmpFile): bool
    {
        $row = $this->games->find($id);
        if ($row === null) {
            return false;
        }
        $this->replaceImage($id, $kind, $tmpFile === null ? null : $this->images->store($tmpFile, "{$id}-{$kind}"));

        return true;
    }

    /**
     * Okładka / grafika z bazy gier: coverSource i heroSource to adresy obrazów IGDB.
     * Błąd pobrania nie cofa zapisu gry – obraz można dodać później.
     *
     * @param  array<string, mixed>  $input
     */
    private function imagesFromSources(int $id, array $input): void
    {
        foreach (['cover' => 'coverSource', 'hero' => 'heroSource'] as $kind => $key) {
            if (! is_string($input[$key] ?? null) || $input[$key] === '') {
                continue;
            }
            try {
                $tmpName = $this->images->storeFromUrl($input[$key], "{$id}-{$kind}");
                $this->replaceImage($id, $kind, $tmpName);
            } catch (\Throwable $e) {
                error_log("Obraz {$kind} gry {$id}: ".$e->getMessage());
            }
        }
    }

    /** @param 'cover'|'hero' $kind */
    private function replaceImage(int $id, string $kind, ?string $file): void
    {
        $row = $this->games->find($id);
        $column = $kind === 'hero' ? 'hero_image' : 'cover_image';
        if ($row[$column] !== $file) {
            $this->images->remove($row[$column]);
        }
        $this->games->update($id, [$column => $file, 'updated_at' => date('c')]);
    }

    /** Poprzednia część musi być w bibliotece i nie może zamknąć koła (gra nie jest kontynuacją samej siebie) */
    private function checkSequel(?int $id, mixed $previousId): void
    {
        $seen = [];
        while ($previousId !== null) {
            if ($previousId === $id || isset($seen[$previousId])) {
                throw new ValidationError($seen === [] ? 'Gra nie może być kontynuacją samej siebie'
                    : 'To powiązanie zamknęłoby koło w serii (gra byłaby swoją własną poprzednią częścią)');
            }
            $seen[$previousId] = true;
            $previous = $this->games->find((int) $previousId);
            if ($previous === null) {
                throw new ValidationError('Nie ma takiej gry w bibliotece');
            }
            $previousId = $previous['sequel_of'] === null ? null : (int) $previous['sequel_of'];
        }
    }

    /** @return list<string> */
    private static function genreNames(mixed $value): array
    {
        if (! is_array($value)) {
            throw new ValidationError('Gatunki muszą być listą');
        }
        $names = array_filter(array_map(static fn (mixed $v): string => trim((string) $v), $value));

        return array_values(array_unique($names));
    }

    private function transaction(callable $fn): mixed
    {
        return Sql::transaction($this->pdo, $fn);
    }
}
