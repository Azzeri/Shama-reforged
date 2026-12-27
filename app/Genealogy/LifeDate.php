<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * A date known to the year, the month or the day, kept as YYYY, YYYY-MM or YYYY-MM-DD.
 * Polish spellings are read too: 1948, 05.1948, 3.05.1948.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class LifeDate
{
    private const MIN_YEAR = 1000;

    /**
     * @throws RuleViolation
     */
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

        throw new RuleViolation(Refusal::InvalidDate);
    }

    /**
     * @throws RuleViolation
     */
    public static function parseYear(?string $input): ?int
    {
        $value = trim((string) $input);
        if ($value === '') {
            return null;
        }
        if (! preg_match('/^\d{4}$/', $value) || (int) $value < self::MIN_YEAR) {
            throw new RuleViolation(Refusal::InvalidYear);
        }

        return (int) $value;
    }

    public static function year(?string $date): ?int
    {
        return $date === null || $date === '' ? null : (int) substr($date, 0, 4);
    }

    /**
     * The date the Polish way: 1948, 05.1948 or 3.05.1948.
     */
    public static function display(?string $date): string
    {
        $parts = explode('-', (string) $date);

        return match (count($parts)) {
            3 => sprintf('%d.%s.%s', (int) $parts[2], $parts[1], $parts[0]),
            2 => sprintf('%s.%s', $parts[1], $parts[0]),
            default => $parts[0],
        };
    }

    private static function build(int $year, ?int $month, ?int $day): string
    {
        if ($year < self::MIN_YEAR || ($month !== null && ($month < 1 || $month > 12))) {
            throw new RuleViolation(Refusal::InvalidDate);
        }
        if ($month === null) {
            return sprintf('%04d', $year);
        }
        if ($day === null) {
            return sprintf('%04d-%02d', $year, $month);
        }
        if (! checkdate($month, $day, $year)) {
            throw new RuleViolation(Refusal::InvalidDate);
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
