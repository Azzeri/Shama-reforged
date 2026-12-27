<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

/**
 * Reguły zapisu gry: domyślny priorytet, komplet przy ukończeniu, data zmiany statusu.
 * Priorytet, komplet i odznaka zostają w bazie przy zmianie statusu (pomyłka nie kasuje wyboru),
 * ale API pokazuje je tylko tam, gdzie mają sens – zob. GamePresenter.
 */
final class GameRules
{
    /**
     * @param  array<string, mixed>|null  $before  stan przed zmianą (null przy dodawaniu)
     * @param  array<string, mixed>  $after  stan po nałożeniu zmian
     * @return array<string, mixed>
     */
    public static function apply(?array $before, array $after, string $now): array
    {
        $status = Status::from((string) $after['status']);
        if ($before === null || $before['status'] !== $after['status']) {
            $after['status_changed_at'] = $now;
        }
        if ($status->hasPriority() && ($after['priority'] ?? null) === null) {
            $after['priority'] = Priority::Normal->value;
        }
        if ($status === Status::Finished && ($after['completion'] ?? null) === null) {
            $after['completion'] = Completion::Bronze->value;
        }
        $after['updated_at'] = $now;
        $after['created_at'] ??= $now;

        return $after;
    }
}
