<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Dashboard\Game\Status;
use App\Dashboard\Game\ValidationError;
use PDO;

final readonly class Settings
{
    /** Domyślna kolejność zakładek biblioteki i grup listy */
    private const DEFAULT_ORDER = [
        'do_ogrania', 'do_kupienia', 'do_sprawdzenia', 'bez_konca', 'ukonczone', 'odpuszczone', 'nie_warto',
    ];

    public function __construct(private PDO $pdo) {}

    /** @return list<string> kolejność statusów (zakładki biblioteki i grupy listy) */
    public function statusOrder(): array
    {
        $stmt = $this->pdo->prepare('SELECT value FROM dashboard_settings WHERE name = ?');
        $stmt->execute(['status_order']);
        $saved = json_decode((string) $stmt->fetchColumn(), true);
        $all = array_values(array_unique(array_merge(
            self::DEFAULT_ORDER,
            array_map(static fn (Status $s): string => $s->value, Status::cases()),
        )));
        if (! is_array($saved)) {
            return $all;
        }
        $order = array_values(array_intersect($saved, $all));

        return array_merge($order, array_values(array_diff($all, $order)));
    }

    /** @param list<string> $order */
    public function setStatusOrder(array $order): void
    {
        $all = array_map(static fn (Status $s): string => $s->value, Status::cases());
        $sorted = $order;
        sort($sorted);
        sort($all);
        if ($sorted !== $all) {
            throw new ValidationError('Kolejność musi zawierać każdy status dokładnie raz');
        }
        $this->pdo->prepare('REPLACE INTO dashboard_settings (name, value) VALUES (?, ?)')
            ->execute(['status_order', json_encode(array_values($order))]);
    }

    public function resetStatusOrder(): void
    {
        $this->pdo->prepare('DELETE FROM dashboard_settings WHERE name = ?')->execute(['status_order']);
    }
}
