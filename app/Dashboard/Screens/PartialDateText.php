<?php

declare(strict_types=1);

namespace App\Dashboard\Screens;

use Illuminate\Support\Carbon;

/**
 * Shows a date stored with year, month or day precision (2024 / 2024-05 / 2024-05-12)
 * as "2024" / "maj 2024" / "12 maj 2024" in the app's language.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class PartialDateText
{
    private const YEAR_LENGTH = 4;

    private const MONTH_LENGTH = 7;

    private const DAY_LENGTH = 10;

    public static function format(?string $value): string
    {
        $value = (string) $value;
        if (preg_match('/^\d{4}(-\d{2}(-\d{2})?)?$/', $value) !== 1) {
            return $value;
        }

        return match (strlen($value)) {
            self::YEAR_LENGTH => $value,
            self::MONTH_LENGTH => self::carbon($value.'-01')->translatedFormat('M Y'),
            default => self::carbon($value)->translatedFormat('j M Y'),
        };
    }

    /** Date part of an ISO timestamp, e.g. the moment a change was detected. */
    public static function day(?string $timestamp): string
    {
        return self::format(substr((string) $timestamp, 0, self::DAY_LENGTH));
    }

    /** Date and time of an ISO timestamp, in the time zone it was saved with. */
    public static function moment(string $timestamp): string
    {
        return Carbon::parse($timestamp)->translatedFormat('j M Y, H:i');
    }

    private static function carbon(string $date): Carbon
    {
        return Carbon::parse($date);
    }
}
