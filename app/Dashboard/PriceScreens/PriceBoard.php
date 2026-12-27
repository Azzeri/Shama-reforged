<?php

declare(strict_types=1);

namespace App\Dashboard\PriceScreens;

use App\Dashboard\Dashboard;
use App\Dashboard\Game\Priority;
use App\Dashboard\Game\Status;
use App\Dashboard\Price\ItadClient;
use App\Dashboard\Price\PriceService;
use App\Dashboard\Price\PriceSettings;
use Collator;
use Illuminate\Support\Str;
use PDO;

/**
 * Data of the Prices screen: watched items with their covers and the "waits for the
 * previous part" mark, sorted and filtered the way the screen shows them.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class PriceBoard
{
    /**
     * Constructor
     */
    public function __construct(
        private PDO $pdo,
        private PriceService $prices,
        private PriceSettings $settings,
        private ItadClient $itad,
    ) {}

    public static function make(): self
    {
        return new self(Dashboard::pdo(), Dashboard::prices(), Dashboard::priceSettings(), Dashboard::itad());
    }

    public function configured(): bool
    {
        return $this->itad->configured();
    }

    /**
     * @return array{interval: int, rule: string, cut: int, skipKeyshops: bool, showEditions: bool,
     *     lastCheckAt: ?string}
     */
    public function settings(): array
    {
        return $this->settings->get();
    }

    /**
     * Names of the enabled shops, the biggest first.
     *
     * @return list<string>
     */
    public function shopNames(): array
    {
        $statement = $this->pdo->prepare('SELECT name FROM shops WHERE enabled = 1 ORDER BY games DESC');
        $statement->execute();

        return array_map(strval(...), array_values($statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function enebaEnabled(): bool
    {
        $statement = $this->pdo->prepare('SELECT enabled FROM shops WHERE source = ?');
        $statement->execute([ShopSource::Eneba->value]);

        return (bool) $statement->fetchColumn();
    }

    /**
     * All watched items, each with `cover` (image file name) and `waiting` (a sequel whose
     * previous part is still in the queue).
     *
     * @return list<array<string, mixed>>
     */
    public function items(): array
    {
        $items = $this->prices->list();
        $games = $this->games(array_column($items, 'gameId'));

        return array_map(static function (array $item) use ($games): array {
            $game = $games[$item['gameId']] ?? null;
            $previous = Status::tryFrom((string) ($game['previous_status'] ?? ''));
            $item['cover'] = $game['cover_image'] ?? null;
            $item['waiting'] = $game !== null
                && $game['sequel_of'] !== null
                && ! $game['sequel_always_show']
                && $previous !== null
                && $previous->isQueued();

            return $item;
        }, $items);
    }

    /**
     * Sorted list. "Someday" items and sequels waiting for the previous part always go
     * to the bottom; a missing value always goes last, whatever the direction.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function sort(array $items, PriceSort $sort, bool $descending): array
    {
        $direction = $descending ? -1 : 1;
        $collator = new Collator('pl_PL');
        $title = static fn (array $a, array $b): int => (int) $collator->compare($a['title'], $b['title']);
        $rank = static fn (array $item): int => (Priority::tryFrom((string) $item['priority']) ?? Priority::Normal)
            ->rank();
        $base = static fn (array $a, array $b): int => [$b['deal'], $rank($a)] <=> [$a['deal'], $rank($b)]
            ?: $title($a, $b);
        $later = static fn (array $item): bool => $item['priority'] === Priority::Someday->value || $item['waiting'];
        $number = static function (int|float|null $a, int|float|null $b, int $direction): int {
            if ($a === null || $b === null) {
                return ($a === null) <=> ($b === null);
            }

            return ($a <=> $b) * $direction;
        };
        usort($items, static fn (array $a, array $b): int => $later($a) <=> $later($b) ?: match ($sort) {
            PriceSort::Title => $title($a, $b) * $direction,
            PriceSort::Price => $number($a['best'], $b['best'], $direction) ?: $base($a, $b),
            PriceSort::Cut => $number($a['cut'], $b['cut'], -$direction) ?: $base($a, $b),
            PriceSort::Low => $number($a['historyLow'], $b['historyLow'], $direction) ?: $base($a, $b),
            PriceSort::Standard => $base($a, $b),
        });

        return $items;
    }

    /**
     * Items whose title, base game or best shop contains the text (case and accents ignored).
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public static function search(array $items, string $query): array
    {
        $needle = self::plain($query);
        if ($needle === '') {
            return $items;
        }

        return array_values(array_filter($items, static fn (array $item): bool => str_contains(
            self::plain("{$item['title']} {$item['gameTitle']} {$item['shop']}"),
            $needle,
        )));
    }

    private static function plain(string $text): string
    {
        return trim(Str::lower(Str::ascii($text)));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function games(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare(
            'SELECT g.id, g.cover_image, g.sequel_of, g.sequel_always_show, p.status AS previous_status'
            .' FROM games g LEFT JOIN games p ON p.id = g.sequel_of'
            ." WHERE g.id IN ({$marks})",
        );
        $statement->execute($ids);
        $out = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(int) $row['id']] = $row;
        }

        return $out;
    }
}
