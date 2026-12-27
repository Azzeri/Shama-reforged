<?php

declare(strict_types=1);

namespace App\Dashboard\Savings;

use DateTimeImmutable;

/**
 * Answers whether the current saving pace is enough to reach the savings goal on time.
 *
 * A pay period starts on the payday and lasts until the next one. The pace is the average
 * balance growth per pay period over the last {@see self::PACE_PERIODS} periods, so interest
 * and withdrawals are included. The payday of the current period counts as still ahead until
 * a balance is noted in that period. Amounts are in grosze, dates are `Y-m-d`.
 *
 * Przeniesione z timetrackera.
 */
final readonly class SavingsProjection
{
    public const int PACE_PERIODS = 6;

    private const string DATE_FORMAT = 'Y-m-d';

    private function __construct(
        public SavingsStatus $status,
        public int $currentBalance,
        public int $targetAmount,
        public int $remainingAmount,
        public int $remainingPaydays,
        public ?string $nextPayday,
        public ?int $requiredMonthly,
        public ?int $averageMonthly,
        public ?int $forecastAtTarget,
        public ?int $monthlyShortfall,
        public ?string $forecastGoalDate,
    ) {}

    /**
     * @param  array<string, int>  $balances  balance by date
     */
    public static function calculate(
        array $balances,
        int $targetAmount,
        string $targetDate,
        int $paydayDay,
        string $today,
    ): self {
        ksort($balances);

        $lastDate = array_key_last($balances);
        $balance = $lastDate === null ? 0 : $balances[$lastDate];
        $remainingAmount = max(0, $targetAmount - $balance);

        $firstOpenPayday = self::periodStart($today, $paydayDay);
        if ($lastDate !== null && $lastDate >= $firstOpenPayday->format(self::DATE_FORMAT)) {
            $firstOpenPayday = self::periodStart($lastDate, $paydayDay)->modify('+1 month');
        }

        $remainingPaydays = 0;
        if ($today <= $targetDate) {
            $payday = $firstOpenPayday;
            while ($payday->format(self::DATE_FORMAT) <= $targetDate) {
                $remainingPaydays++;
                $payday = $payday->modify('+1 month');
            }
        }

        $average = self::averageMonthly($balances, $paydayDay);
        $required = $remainingPaydays > 0 ? (int) ceil($remainingAmount / $remainingPaydays) : null;
        $forecast = $average === null ? null : $balance + $average * $remainingPaydays;

        $goalDate = null;
        if ($remainingAmount > 0 && $average !== null && $average > 0) {
            $months = (int) ceil($remainingAmount / $average) - 1;
            $goalDate = $firstOpenPayday->modify("+{$months} month")->format(self::DATE_FORMAT);
        }

        $status = match (true) {
            $remainingAmount === 0 => SavingsStatus::Reached,
            $remainingPaydays === 0 => SavingsStatus::Overdue,
            $average === null => SavingsStatus::NoData,
            $forecast >= $targetAmount => SavingsStatus::OnTrack,
            default => SavingsStatus::Behind,
        };

        return new self(
            $status,
            $balance,
            $targetAmount,
            $remainingAmount,
            $remainingPaydays,
            $remainingPaydays > 0 ? $firstOpenPayday->format(self::DATE_FORMAT) : null,
            $required,
            $average,
            $forecast,
            $status === SavingsStatus::Behind ? $required - $average : null,
            $goalDate,
        );
    }

    public function percent(): float
    {
        if ($this->targetAmount <= 0) {
            return 100.0;
        }

        return min(100.0, round($this->currentBalance / $this->targetAmount * 100, 1));
    }

    /**
     * @return array<string, int|float|string|null>
     */
    public function toArray(): array
    {
        return ['status' => $this->status->value, 'percent' => $this->percent()] + get_object_vars($this);
    }

    /**
     * @param  array<string, int>  $balances  balance by date, sorted by date
     */
    private static function averageMonthly(array $balances, int $paydayDay): ?int
    {
        $lastDate = array_key_last($balances);
        if ($lastDate === null) {
            return null;
        }

        $lastPeriod = self::periodIndex($lastDate, $paydayDay);

        foreach ($balances as $date => $balance) {
            $periods = $lastPeriod - self::periodIndex($date, $paydayDay);

            if ($periods >= 1 && $periods <= self::PACE_PERIODS) {
                return (int) round(($balances[$lastDate] - $balance) / $periods);
            }
        }

        return null;
    }

    private static function periodStart(string $date, int $paydayDay): DateTimeImmutable
    {
        $day = new DateTimeImmutable($date);
        $payday = $day->setDate((int) $day->format('Y'), (int) $day->format('n'), $paydayDay);

        return $payday > $day ? $payday->modify('-1 month') : $payday;
    }

    private static function periodIndex(string $date, int $paydayDay): int
    {
        $start = self::periodStart($date, $paydayDay);

        return (int) $start->format('Y') * 12 + (int) $start->format('n');
    }
}
