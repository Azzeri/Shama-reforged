<?php

declare(strict_types=1);

namespace App\Quests;

/**
 * State of a quest. Only done and skipped are stored: a quest with no entry is to do.
 *
 * @author Mariusz Waloszczyk
 */
enum QuestState: string
{
    case Todo = 'todo';
    case Done = 'done';
    case Skipped = 'skipped';

    /** True for a value that may be stored in a progress entry. */
    public static function isStored(mixed $value): bool
    {
        return $value === self::Done->value || $value === self::Skipped->value;
    }
}
