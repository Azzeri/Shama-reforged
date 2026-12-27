<?php

declare(strict_types=1);

namespace App\Dashboard\PriceScreens;

use Illuminate\Support\Carbon;

/**
 * Texts of the price screens: money, check times, threshold and distance labels.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class PriceText
{
    public static function money(float $value): string
    {
        return number_format($value, 2, ',', "\u{00A0}")."\u{00A0}zł";
    }

    /**
     * Value for a money field: "12,34", empty when there is none.
     */
    public static function moneyInput(?float $value): string
    {
        return $value === null ? '' : number_format($value, 2, ',', '');
    }

    /**
     * "today, 14:52" or "22 Dec, 14:52"; $never when there was no check yet.
     */
    public static function when(?string $iso, string $never): string
    {
        if ($iso === null || $iso === '') {
            return $never;
        }
        $date = Carbon::parse($iso)->setTimezone((string) config('app.timezone'));

        return $date->isToday()
            ? __('today, :time', ['time' => $date->format('H:i')])
            : $date->translatedFormat('j M, H:i');
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public static function interval(array $settings): string
    {
        return (int) $settings['interval'] === 24
            ? __('every day')
            : __('every :hours h', ['hours' => $settings['interval']]);
    }

    /**
     * The threshold of an item as shown on its button.
     *
     * @param  array<string, mixed>  $item
     */
    public static function threshold(array $item): string
    {
        return match (PriceRule::tryFrom((string) $item['rule'])) {
            PriceRule::Percent => __('discount ≥ :cut%', ['cut' => $item['cutThreshold']]),
            PriceRule::HistoryLow => __('history low'),
            default => $item['amountThreshold'] !== null
                ? self::money((float) $item['amountThreshold'])
                : __('set the amount'),
        };
    }

    /**
     * The default rule from the settings, in words.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function defaultRule(array $settings): string
    {
        return match (PriceRule::tryFrom((string) $settings['rule'])) {
            PriceRule::Percent => __('discount ≥ :cut%', ['cut' => $settings['cut']]),
            PriceRule::HistoryLow => __('history low'),
            default => __('amount set per game'),
        };
    }

    /**
     * How far the best price is from the threshold; null when it cannot be told.
     *
     * @param  array<string, mixed>  $item
     */
    public static function distance(array $item): ?string
    {
        if ($item['best'] === null) {
            return null;
        }
        $rule = PriceRule::tryFrom((string) $item['rule']);
        if ($rule === PriceRule::Amount && $item['amountThreshold'] !== null) {
            return __('+:amount to the threshold', ['amount' => self::money($item['best'] - $item['amountThreshold'])]);
        }
        if ($rule === PriceRule::Percent && $item['cutThreshold'] !== null) {
            return __('discount :cut%, threshold :threshold%', [
                'cut' => $item['cut'] ?? 0,
                'threshold' => $item['cutThreshold'],
            ]);
        }
        if ($rule === PriceRule::HistoryLow && $item['historyLow'] !== null) {
            return __('+:amount to the low', ['amount' => self::money($item['best'] - $item['historyLow'])]);
        }

        return null;
    }
}
