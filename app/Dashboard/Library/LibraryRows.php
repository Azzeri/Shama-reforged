<?php

declare(strict_types=1);

namespace App\Dashboard\Library;

use App\Dashboard\Dlc\DlcStatus;
use App\Dashboard\Game\GameService;
use App\Dashboard\Game\PartialDate;
use App\Dashboard\Game\Status;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

/**
 * The library as the games screen needs it: one light row per game, in the library's fixed order,
 * with everything that depends on other games, on prices or on today's date already worked out.
 * Empty values are left out to keep the page small.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class LibraryRows
{
    private const string CURRENCY = 'zł';

    private const string NBSP = "\u{a0}";

    private const string NO_DATE_KEY = '9999';

    /**
     * Constructor
     */
    public function __construct(private GameService $games) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function all(string $today): array
    {
        $games = $this->games->library($today);
        $byId = array_column($games, null, 'id');
        $prices = $this->bestPrices();

        return array_map(
            fn (array $game): array => $this->row($game, $byId, $prices[$game['id']] ?? null, $today),
            $games,
        );
    }

    /**
     * @param  array<string, mixed>  $game
     * @param  array<int, array<string, mixed>>  $byId
     * @param  array<string, mixed>|null  $price
     * @return array<string, mixed>
     */
    private function row(array $game, array $byId, ?array $price, string $today): array
    {
        $status = Status::from($game['status']);
        $dlcs = array_filter($game['dlcs'], static fn (array $dlc): bool => ! $dlc['hidden']);
        $counted = array_filter($dlcs, static fn (array $dlc): bool => $dlc['status'] !== DlcStatus::Skipped->value);
        $finished = static fn (array $dlc): bool => $dlc['status'] === DlcStatus::Finished->value;
        $paid = array_filter(array_column($dlcs, 'purchasePrice'), static fn (mixed $value): bool => $value !== null);
        $deal = $status === Status::ToBuy && $price !== null && (bool) $price['deal'];
        $date = $game['releaseDate'];
        $unreleased = $date === null ? ! $status->isOwned() : ! PartialDate::isPast($date, $today);

        $row = [
            'id' => $game['id'],
            'title' => $game['title'],
            'cover' => $game['coverUrl'] === null ? null : basename($game['coverUrl']),
            'status' => $status->value,
            'priority' => $game['priority'],
            'coop' => $game['coopTogether'],
            'weak' => $game['weakHardware'],
            'completion' => $game['completion'],
            'badge' => $game['badge'],
            'dlcDone' => count(array_filter($counted, $finished)),
            'dlcTotal' => count($counted),
            'waits' => $this->waitsFor($game, $byId),
            'meta' => $status === Status::ToBuy ? self::priceText($price) : self::meta($game, $status, $today),
            'deal' => $deal,
            'unreleased' => $unreleased,
            'releaseEnd' => $status === Status::ToCheck && $unreleased ? self::releaseEnd($date) : null,
            'hours' => $game['playtimeHours'],
            'spent' => ($game['purchasePrice'] ?? 0) + array_sum($paid),
            'priced' => $game['purchasePrice'] !== null || $paid !== [],
            'finishedYear' => $game['finishedAt'] === null ? null : substr($game['finishedAt'], 0, 4),
        ];

        return array_filter(
            $row,
            static fn (mixed $value): bool => $value !== null && $value !== false && $value !== '' && $value !== 0,
        );
    }

    /**
     * Title of the previous part the game still waits for, or null. Only a previous part that is still
     * in the queue holds its sequel back.
     *
     * @param  array<string, mixed>  $game
     * @param  array<int, array<string, mixed>>  $byId
     */
    private function waitsFor(array $game, array $byId): ?string
    {
        if ($game['sequelOf'] === null || $game['sequelAlwaysShow']) {
            return null;
        }
        $previous = $byId[$game['sequelOf']] ?? null;

        return $previous !== null && Status::from($previous['status'])->isQueued() ? $previous['title'] : null;
    }

    /**
     * Third line of a tile – it depends on the status.
     *
     * @param  array<string, mixed>  $game
     */
    private static function meta(array $game, Status $status, string $today): string
    {
        return match ($status) {
            Status::ToPlay => match (true) {
                $game['hltbMain'] !== null => __('story ~:hours', ['hours' => self::hours($game['hltbMain'])]),
                $game['hltbExtra'] !== null => __('~:hours with extras', ['hours' => self::hours($game['hltbExtra'])]),
                default => '',
            },
            Status::Finished => implode(' · ', array_filter([
                $game['finishedAt'] === null ? null : substr($game['finishedAt'], 0, 4),
                $game['playtimeHours'] === null
                    ? null
                    : ($game['playtimeApprox'] ? '~' : '').self::hours($game['playtimeHours']),
            ])),
            Status::ToCheck => self::releaseText($game, $today),
            default => '',
        };
    }

    /**
     * @param  array<string, mixed>  $game
     */
    private static function releaseText(array $game, string $today): string
    {
        $date = $game['releaseDate'];
        if ($date === null) {
            return __('release: no date');
        }
        if (! PartialDate::isPast($date, $today)) {
            return __('release :date', ['date' => self::dateText($date)]);
        }

        return $game['steamScore'] !== null
            ? __('Released · Steam :score%', ['score' => $game['steamScore']])
            : __('Released – check the reviews');
    }

    /**
     * Best price from the shops (the prices screen keeps it up to date).
     *
     * @param  array<string, mixed>|null  $price
     */
    private static function priceText(?array $price): string
    {
        if ($price === null) {
            return '';
        }
        $amount = Number::format($price['best_cents'] / 100, 2, locale: app()->getLocale()).self::NBSP.self::CURRENCY;
        $cut = (int) $price['best_cut'] > 0 ? ' (−'.(int) $price['best_cut'].'%)' : '';

        return implode(' · ', array_filter([$amount, $price['shop']])).$cut;
    }

    /**
     * @return array<int, array<string, mixed>> game id => best price row
     */
    private function bestPrices(): array
    {
        return DB::table('price_items as p')
            ->leftJoin('shops as s', 's.id', '=', 'p.best_shop_id')
            ->whereNotNull('p.game_id')
            ->whereNotNull('p.best_cents')
            ->get(['p.game_id', 'p.best_cents', 'p.best_cut', 'p.deal', 's.name as shop'])
            ->map(static fn (object $row): array => (array) $row)
            ->keyBy('game_id')
            ->all();
    }

    private static function hours(float $value): string
    {
        return Number::format($value, maxPrecision: 1, locale: app()->getLocale()).' h';
    }

    /**
     * 2024 / 2024-05 / 2024-05-12 as "2024" / "May 2024" / "12 May 2024" in the user's language.
     */
    private static function dateText(string $date): string
    {
        $parts = array_map(intval(...), explode('-', $date));
        if (count($parts) === 1) {
            return $date;
        }
        $day = Carbon::createFromDate($parts[0], $parts[1], $parts[2] ?? 1);

        return $day->translatedFormat(count($parts) === 3 ? 'j M Y' : 'M Y');
    }

    /**
     * Sort key of an announced game: the end of the period its date names; games without a date go last.
     */
    private static function releaseEnd(?string $date): string
    {
        return match (true) {
            $date === null => self::NO_DATE_KEY,
            strlen($date) === 4 => $date.'-12-32',
            strlen($date) === 7 => $date.'-32',
            default => $date,
        };
    }
}
