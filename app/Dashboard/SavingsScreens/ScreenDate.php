<?php

declare(strict_types=1);

namespace App\Dashboard\SavingsScreens;

use Illuminate\Support\Carbon;

/**
 * Dates of the savings screen written out in the language of the application.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class ScreenDate
{
    private const string DAY_FORMAT = 'j F Y';

    private const string MONTH_FORMAT = 'F Y';

    private const string SHORT_MONTH_FORMAT = 'M Y';

    /**
     * Full date, e.g. "10 maja 2028".
     */
    public static function day(string $date): string
    {
        return self::parse($date)->translatedFormat(self::DAY_FORMAT);
    }

    /**
     * Month and year, e.g. "luty 2028".
     */
    public static function month(string $date): string
    {
        return self::parse($date)->translatedFormat(self::MONTH_FORMAT);
    }

    /**
     * Short month and year for chart axes, e.g. "lut 2028".
     */
    public static function shortMonth(string $date): string
    {
        return self::parse($date)->translatedFormat(self::SHORT_MONTH_FORMAT);
    }

    private static function parse(string $date): Carbon
    {
        $day = Carbon::parse(substr($date, 0, 10));
        $day->locale(app()->getLocale());

        return $day;
    }
}
