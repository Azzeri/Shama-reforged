<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

/**
 * Data z dokładnością do roku, miesiąca albo dnia, zapisywana jako YYYY, YYYY-MM albo YYYY-MM-DD.
 * Przyjmuje też polskie zapisy: 2024, 05.2024, 12.05.2024.
 */
final class PartialDate
{
    public static function parse(?string $input): ?string
    {
        $value = trim((string) $input);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(\d{4})(?:-(\d{1,2})(?:-(\d{1,2}))?)?$/', $value, $m)) {
            return self::build((int) $m[1], isset($m[2]) ? (int) $m[2] : null, isset($m[3]) ? (int) $m[3] : null);
        }
        if (preg_match('/^(?:(\d{1,2})\.)?(\d{1,2})\.(\d{4})$/', $value, $m)) {
            return self::build((int) $m[3], (int) $m[2], $m[1] !== '' ? (int) $m[1] : null);
        }
        throw new ValidationError("Nieprawidłowa data: {$value} (np. 2024, 05.2024, 12.05.2024)");
    }

    private static function build(int $year, ?int $month, ?int $day): string
    {
        if ($year < 1970 || $year > 2100) {
            throw new ValidationError("Nieprawidłowy rok: {$year}");
        }
        if ($month === null) {
            return sprintf('%04d', $year);
        }
        if ($month < 1 || $month > 12) {
            throw new ValidationError("Nieprawidłowy miesiąc: {$month}");
        }
        if ($day === null) {
            return sprintf('%04d-%02d', $year, $month);
        }
        if (! checkdate($month, $day, $year)) {
            throw new ValidationError(sprintf('Nieprawidłowa data: %02d.%02d.%04d', $day, $month, $year));
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /** Czy data (także częściowa) już minęła – dla roku/miesiąca liczy się ich koniec */
    public static function isPast(string $date, string $today): bool
    {
        $end = match (strlen($date)) {
            4 => $date.'-12-31',
            7 => date('Y-m-t', (int) strtotime($date.'-01')),
            default => $date,
        };

        return $end <= $today;
    }
}
