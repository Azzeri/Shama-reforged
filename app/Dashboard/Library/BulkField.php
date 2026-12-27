<?php

declare(strict_types=1);

namespace App\Dashboard\Library;

/**
 * Game fields that the library can change for many selected games at once.
 * The values are the field names the games service accepts.
 *
 * @author Mariusz Waloszczyk
 */
enum BulkField: string
{
    case Status = 'status';
    case Priority = 'priority';
    case CoopTogether = 'coopTogether';
    case WeakHardware = 'weakHardware';

    public function isFlag(): bool
    {
        return $this === self::CoopTogether || $this === self::WeakHardware;
    }
}
