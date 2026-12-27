<?php

declare(strict_types=1);

namespace App\Dashboard\Card;

use Illuminate\Support\Carbon;

/**
 * Formats the game card's values: partial dates, money, hours.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class CardFormat
{
    private const FULL_DATE = '/^\d{4}-\d{2}-\d{2}$/';

    /**
     * 2024 / 2024-05 / 2024-05-12 → "2024" / "maj 2024" / "12 maj 2024".
     */
    public static function date(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $parts = explode('-', $value);
        if (count($parts) === 1) {
            return $parts[0];
        }
        $date = Carbon::parse(count($parts) === 3 ? $value : $value.'-01');

        $date->locale(app()->getLocale());

        return $date->translatedFormat(count($parts) === 3 ? 'j M Y' : 'M Y');
    }

    public static function year(?string $value): ?string
    {
        return $value === null || $value === '' ? null : substr($value, 0, 4);
    }

    public static function isFullDate(?string $value): bool
    {
        return $value !== null && preg_match(self::FULL_DATE, $value) === 1;
    }

    /**
     * A date picker holds only full dates; a year or a month alone stays out of it.
     */
    public static function isPartialDate(?string $value): bool
    {
        return $value !== null && $value !== '' && ! self::isFullDate($value);
    }

    public static function dateInput(?string $value): string
    {
        return self::isFullDate($value) ? (string) $value : '';
    }

    public static function money(float|int $value): string
    {
        return number_format((float) $value, 2, ',', "\u{a0}")."\u{a0}zł";
    }

    public static function moneyInput(float|int|null $value): string
    {
        return $value === null ? '' : number_format((float) $value, 2, ',', '');
    }

    public static function hours(float|int $value): string
    {
        return self::number($value)."\u{a0}h";
    }

    public static function number(float|int|null $value): string
    {
        if ($value === null) {
            return '';
        }

        return floor((float) $value) === (float) $value
            ? (string) (int) $value
            : str_replace('.', ',', (string) round((float) $value, 1));
    }
}
