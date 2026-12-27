<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

/**
 * Zamienia dane z API (camelCase, częściowe) na kolumny tabeli games, z walidacją.
 * Klucze spoza listy są ignorowane; obrazy i gatunki obsługuje się osobno.
 */
final class GameInput
{
    private const TEXT = [
        'title' => 'title', 'developer' => 'developer', 'publisher' => 'publisher',
        'country' => 'country', 'badgeNote' => 'badge_note', 'note' => 'note', 'steamLabel' => 'steam_label',
        'steamAppId' => 'steam_app_id',
    ];

    private const DATES = [
        'releaseDate' => 'release_date', 'purchaseDate' => 'purchase_date',
        'startedAt' => 'started_at', 'finishedAt' => 'finished_at',
    ];

    private const BOOLS = [
        'playingNow' => 'playing_now', 'weakHardware' => 'weak_hardware',
        'coopTogether' => 'coop_together', 'playtimeApprox' => 'playtime_approx',
        'sequelAlwaysShow' => 'sequel_always_show',
    ];

    private const HOURS = [
        'playtimeHours' => 'playtime_hours', 'hltbMain' => 'hltb_main',
        'hltbExtra' => 'hltb_extra', 'hltbComplete' => 'hltb_complete',
    ];

    private const SCORES = ['steamScore' => 'steam_score', 'criticScore' => 'critic_score'];

    /**
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed> kolumny do zapisania
     */
    public static function columns(array $patch): array
    {
        $out = [];
        foreach ($patch as $key => $value) {
            match (true) {
                isset(self::TEXT[$key]) => $out[self::TEXT[$key]] = self::text($value),
                isset(self::DATES[$key]) => $out[self::DATES[$key]] = PartialDate::parse(self::text($value)),
                isset(self::BOOLS[$key]) => $out[self::BOOLS[$key]] = $value ? 1 : 0,
                isset(self::HOURS[$key]) => $out[self::HOURS[$key]] = self::number($value, $key),
                isset(self::SCORES[$key]) => $out[self::SCORES[$key]] = self::score($value),
                $key === 'status' => $out['status'] = self::enum(Status::class, $value, 'status', false),
                $key === 'priority' => $out['priority'] = self::enum(Priority::class, $value, 'priorytet'),
                $key === 'completion' => $out['completion'] = self::enum(Completion::class, $value, 'komplet'),
                $key === 'badge' => $out['badge'] = self::enum(Badge::class, $value, 'odznaka'),
                $key === 'ownedOn' => $out['owned_on'] = self::ownedOn($value),
                $key === 'purchasePrice' => $out['purchase_price_cents'] = self::cents($value),
                $key === 'igdbId' => $out['igdb_id'] = $value === null ? null : (int) $value,
                $key === 'sequelOf' => $out['sequel_of'] = $value === null || $value === '' ? null : (int) $value,
                $key === 'igdbSnapshot' => $out['api_snapshot'] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : null,
                default => null,
            };
        }
        if (array_key_exists('title', $out) && $out['title'] === null) {
            throw new ValidationError('Tytuł jest wymagany');
        }

        return $out;
    }

    private static function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_scalar($value)) {
            throw new ValidationError('Oczekiwano tekstu');
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private static function number(mixed $value, string $field): ?float
    {
        $text = self::text($value);
        if ($text === null) {
            return null;
        }
        $text = str_replace([' ', ','], ['', '.'], $text);
        if (! is_numeric($text) || (float) $text < 0) {
            throw new ValidationError("Nieprawidłowa liczba ({$field}): {$value}");
        }

        return round((float) $text, 1);
    }

    private static function score(mixed $value): ?int
    {
        $number = self::number($value, 'ocena');

        return $number === null ? null : (int) round(min(100, $number));
    }

    private static function cents(mixed $value): ?int
    {
        $text = self::text($value);
        if ($text === null) {
            return null;
        }
        $text = str_replace([' ', "\u{a0}", 'zł', ','], ['', '', '', '.'], $text);
        if (! is_numeric($text) || (float) $text < 0) {
            throw new ValidationError("Nieprawidłowa cena: {$value}");
        }

        return (int) round((float) $text * 100);
    }

    /**
     * @template T of \BackedEnum
     *
     * @param  class-string<T>  $enum
     */
    private static function enum(string $enum, mixed $value, string $field, bool $nullable = true): ?string
    {
        if (($value === null || $value === '') && $nullable) {
            return null;
        }
        $case = is_string($value) ? $enum::tryFrom($value) : null;
        if ($case === null) {
            throw new ValidationError("Nieprawidłowa wartość ({$field}): ".json_encode($value));
        }

        return (string) $case->value;
    }

    private static function ownedOn(mixed $value): string
    {
        $list = [];
        foreach (is_array($value) ? $value : [] as $item) {
            $list[] = self::enum(OwnedOn::class, $item, 'gdzie mam', false);
        }

        return json_encode(array_values(array_unique($list)), JSON_THROW_ON_ERROR);
    }
}
