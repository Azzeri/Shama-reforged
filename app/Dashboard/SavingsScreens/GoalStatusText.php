<?php

declare(strict_types=1);

namespace App\Dashboard\SavingsScreens;

use App\Dashboard\Savings\SavingsStatus;

/**
 * Words for the assessment of a savings goal: the headline, the sentence under it, the short
 * label for lists and the tone that picks the colours.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class GoalStatusText
{
    public const string TONE_GOOD = 'done';

    public const string TONE_BAD = 'watch';

    public const string TONE_NONE = 'plain';

    /**
     * Badge tone for a status value: on track and reached are good, behind and overdue need attention.
     */
    public static function tone(string $status): string
    {
        return match (SavingsStatus::from($status)) {
            SavingsStatus::OnTrack, SavingsStatus::Reached => self::TONE_GOOD,
            SavingsStatus::Behind, SavingsStatus::Overdue => self::TONE_BAD,
            SavingsStatus::NoData => self::TONE_NONE,
        };
    }

    /**
     * Short label for lists and tables.
     */
    public static function short(string $status): string
    {
        return match (SavingsStatus::from($status)) {
            SavingsStatus::OnTrack => __('on track'),
            SavingsStatus::Reached => __('reached'),
            SavingsStatus::Behind => __('too slow'),
            SavingsStatus::Overdue => __('past the deadline'),
            SavingsStatus::NoData => __('not enough data'),
        };
    }

    /**
     * Headline of the status banner.
     *
     * @param  array<string, mixed>  $projection
     */
    public static function title(array $projection): string
    {
        return match (SavingsStatus::from($projection['status'])) {
            SavingsStatus::OnTrack => __('On track'),
            SavingsStatus::Reached => __('Goal reached'),
            SavingsStatus::Behind => __('Too slow: :amount a month short', [
                'amount' => Money::whole((int) ($projection['monthlyShortfall'] ?? 0)),
            ]),
            SavingsStatus::Overdue => __('The deadline has passed, :amount short', [
                'amount' => Money::whole((int) $projection['remainingAmount']),
            ]),
            SavingsStatus::NoData => __('Not enough data to judge the pace'),
        };
    }

    /**
     * Sentence under the headline: what the current pace gives on the goal date.
     *
     * @param  array{targetDate: string, projection: array<string, mixed>}  $goal
     */
    public static function detail(array $goal): string
    {
        $projection = $goal['projection'];
        $status = SavingsStatus::from($projection['status']);

        if ($status === SavingsStatus::NoData) {
            return __('The pace will be worked out after the second balance entry (from a later month).');
        }

        if ($status === SavingsStatus::Reached) {
            return __('Balance :balance against a goal of :target.', [
                'balance' => Money::whole((int) $projection['currentBalance']),
                'target' => Money::whole((int) $projection['targetAmount']),
            ]);
        }

        if ($projection['forecastAtTarget'] === null) {
            return '';
        }

        $detail = __('At the current pace there will be :forecast of :target on :date.', [
            'forecast' => Money::whole((int) $projection['forecastAtTarget']),
            'target' => Money::whole((int) $projection['targetAmount']),
            'date' => ScreenDate::day($goal['targetDate']),
        ]);

        if ($projection['forecastGoalDate'] === null) {
            return $detail;
        }

        return $detail.' '.__('The goal falls in :month.', [
            'month' => ScreenDate::month($projection['forecastGoalDate']),
        ]);
    }
}
