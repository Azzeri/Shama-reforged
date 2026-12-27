<?php

declare(strict_types=1);

namespace App\Dashboard\SavingsScreens;

/**
 * Formats amounts kept in grosze for the savings screen: whole zloty for reading, a plain
 * decimal for form fields and a short form for chart axes.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Money
{
    private const int GROSZE = 100;

    private const int GROUPING_FROM = 10000;

    private const int THOUSAND = 1000;

    private const string NBSP = "\u{a0}";

    private const string CURRENCY = 'zł';

    /**
     * Whole zloty the Polish way: "6824 zł", "177 160 zł" (thousands are grouped from five digits up).
     */
    public static function whole(int $grosze): string
    {
        return self::number((int) round($grosze / self::GROSZE)).self::NBSP.self::CURRENCY;
    }

    /**
     * Value for an amount field, e.g. "25000,50".
     */
    public static function input(int $grosze): string
    {
        return number_format($grosze / self::GROSZE, 2, ',', '');
    }

    /**
     * Short axis label: thousands of zloty with at most one decimal ("2,5"), or null below a thousand.
     */
    public static function thousands(int $grosze): ?string
    {
        $zloty = $grosze / self::GROSZE;

        if (abs($zloty) < self::THOUSAND) {
            return null;
        }

        $value = round($zloty / self::THOUSAND, 1);

        return number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 1, ',', self::NBSP);
    }

    /**
     * Percent with a decimal comma, e.g. "59,1".
     */
    public static function percent(float $percent): string
    {
        return str_replace('.', ',', (string) $percent);
    }

    private static function number(int $zloty): string
    {
        return abs($zloty) < self::GROUPING_FROM
            ? (string) $zloty
            : number_format($zloty, 0, ',', self::NBSP);
    }
}
