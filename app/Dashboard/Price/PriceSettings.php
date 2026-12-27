<?php

declare(strict_types=1);

namespace App\Dashboard\Price;

use App\Dashboard\Game\ValidationError;
use PDO;

/** Ustawienia śledzenia cen (strona Sklepy); trzymane jako JSON w tabeli settings */
final readonly class PriceSettings
{
    public const INTERVALS = [3, 6, 12, 24];

    public const RULES = ['pct', 'low', 'amt'];

    private const DEFAULTS = [
        'interval' => 6, 'rule' => 'pct', 'cut' => 30, 'skipKeyshops' => true, 'showEditions' => false,
        'lastCheckAt' => null,
    ];

    public function __construct(private PDO $pdo) {}

    /** @return array{interval: int, rule: string, cut: int, skipKeyshops: bool, showEditions: bool, lastCheckAt: ?string} */
    public function get(): array
    {
        $stmt = $this->pdo->prepare('SELECT value FROM dashboard_settings WHERE name = ?');
        $stmt->execute(['prices']);
        $saved = json_decode((string) $stmt->fetchColumn(), true);

        return array_merge(self::DEFAULTS, is_array($saved) ? array_intersect_key($saved, self::DEFAULTS) : []);
    }

    /** Początek bieżącego okna sprawdzania: ostatnia pełna godzina podzielna przez interwał (od północy) */
    public static function slotStart(\DateTimeImmutable $now, int $interval): \DateTimeImmutable
    {
        $hour = intdiv((int) $now->format('G'), $interval) * $interval;

        return $now->setTime($hour, 0);
    }

    /** @param array<string, mixed> $patch */
    public function update(array $patch): array
    {
        $current = $this->get();
        foreach ($patch as $key => $value) {
            match ($key) {
                'interval' => in_array((int) $value, self::INTERVALS, true)
                    ? $current['interval'] = (int) $value : throw new ValidationError('Nieprawidłowa częstotliwość'),
                'rule' => in_array($value, self::RULES, true) ? $current['rule'] = $value : throw new ValidationError('Nieprawidłowy próg'),
                'cut' => (int) $value >= 1 && (int) $value <= 99 ? $current['cut'] = (int) $value : throw new ValidationError('Rabat 1–99%'),
                'skipKeyshops', 'showEditions' => $current[$key] = (bool) $value,
                'lastCheckAt' => $current['lastCheckAt'] = is_string($value) ? $value : null,
                default => null,
            };
        }
        $this->pdo->prepare('REPLACE INTO dashboard_settings (name, value) VALUES (?, ?)')->execute(['prices', json_encode($current)]);

        return $current;
    }
}
