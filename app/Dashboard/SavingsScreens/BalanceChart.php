<?php

declare(strict_types=1);

namespace App\Dashboard\SavingsScreens;

use DateTimeImmutable;

/**
 * Geometry of the "balance against the plan" chart: noted balances as a line, the plan of equal
 * instalments from the first balance to the goal, the forecast at the current pace and the goal level.
 * All coordinates are in the units of the SVG view box.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class BalanceChart
{
    private const int TICKS = 4;

    /** Smallest distance of a year label from the labels at both ends of the time axis. */
    private const float YEAR_LABEL_GAP = 72.0;

    private const array NICE_STEPS = [1, 2, 2.5, 5, 10];

    /**
     * Constructor
     *
     * @param  list<array{x: float, y: float, date: string, balance: int}>  $points
     * @param  array{x1: float, y1: float, x2: float, y2: float}  $plan
     * @param  array{x1: float, y1: float, x2: float, y2: float}|null  $forecast
     * @param  list<array{y: float, amount: int}>  $amountTicks
     * @param  list<array{x: float, year: int}>  $yearTicks
     */
    private function __construct(
        public int $width,
        public int $height,
        public float $left,
        public float $right,
        public float $top,
        public float $bottom,
        public array $points,
        public array $plan,
        public ?array $forecast,
        public float $targetY,
        public array $amountTicks,
        public array $yearTicks,
        public string $fromDate,
        public string $toDate,
    ) {}

    /**
     * @param  list<array{date: string, balance: int}>  $entries  newest first, as the overview returns them
     * @param  array{targetAmount: int, targetDate: string, projection: array<string, mixed>}  $goal
     * @return self|null null when there is nothing to draw (no entries, no time span or no amounts)
     */
    public static function build(array $entries, array $goal, int $width, int $height, int $leftPad): ?self
    {
        if ($entries === []) {
            return null;
        }

        $entries = array_reverse($entries);
        $first = $entries[0];
        $last = $entries[count($entries) - 1];
        $targetAmount = (int) $goal['targetAmount'];
        $targetDate = (string) $goal['targetDate'];
        $forecastAmount = $goal['projection']['forecastAtTarget'] ?? null;

        $from = self::time($first['date']);
        $toDate = max($targetDate, $last['date']);
        $to = self::time($toDate);
        $max = max($targetAmount, (int) ($forecastAmount ?? 0), ...array_column($entries, 'balance'));

        if ($to <= $from || $max <= 0) {
            return null;
        }

        $step = self::step($max);
        $ceiling = (int) (ceil($max / $step) * $step);

        $left = (float) $leftPad;
        $right = $width - 14.0;
        $top = 22.0;
        $bottom = $height - 30.0;

        $x = static fn (string $date): float => round(
            $left + (self::time($date) - $from) / ($to - $from) * ($right - $left),
            1,
        );
        $y = static fn (int $amount): float => round(
            $bottom - max(0, $amount) / $ceiling * ($bottom - $top),
            1,
        );

        $targetX = $x($targetDate);
        $targetY = $y($targetAmount);

        $amountTicks = [];
        for ($amount = 0; $amount <= $ceiling; $amount += $step) {
            $amountTicks[] = ['y' => $y($amount), 'amount' => $amount];
        }

        $yearTicks = [];
        for ($year = (int) substr($first['date'], 0, 4) + 1; $year <= (int) substr($toDate, 0, 4); $year++) {
            $yearX = $x("{$year}-01-01");
            if ($yearX - $left >= self::YEAR_LABEL_GAP && $right - $yearX >= self::YEAR_LABEL_GAP) {
                $yearTicks[] = ['x' => $yearX, 'year' => $year];
            }
        }

        return new self(
            $width,
            $height,
            $left,
            $right,
            $top,
            $bottom,
            array_map(static fn (array $entry): array => [
                'x' => $x($entry['date']),
                'y' => $y($entry['balance']),
                'date' => $entry['date'],
                'balance' => $entry['balance'],
            ], $entries),
            ['x1' => $x($first['date']), 'y1' => $y($first['balance']), 'x2' => $targetX, 'y2' => $targetY],
            $forecastAmount !== null && $last['date'] < $targetDate
                ? [
                    'x1' => $x($last['date']),
                    'y1' => $y($last['balance']),
                    'x2' => $targetX,
                    'y2' => $y((int) $forecastAmount),
                ]
                : null,
            $targetY,
            $amountTicks,
            $yearTicks,
            $first['date'],
            $toDate,
        );
    }

    /**
     * Points of the balance line for the `points` attribute of a polyline.
     */
    public function polyline(): string
    {
        return implode(' ', array_map(
            static fn (array $point): string => "{$point['x']},{$point['y']}",
            $this->points,
        ));
    }

    /**
     * A round distance between amount ticks that gives about {@see self::TICKS} of them.
     */
    private static function step(int $max): int
    {
        $rough = $max / self::TICKS;
        $magnitude = 10 ** (int) floor(log10($rough));

        foreach (self::NICE_STEPS as $nice) {
            if ($nice * $magnitude >= $rough) {
                return max(1, (int) round($nice * $magnitude));
            }
        }

        return max(1, (int) round($rough));
    }

    private static function time(string $date): int
    {
        return (new DateTimeImmutable($date))->getTimestamp();
    }
}
