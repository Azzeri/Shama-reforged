<?php

declare(strict_types=1);

namespace App\Dashboard\Game;

enum Priority: string
{
    case OnRadar = 'na_oku';
    case Normal = 'normalny';
    case Someday = 'kiedys';

    public function rank(): int
    {
        return match ($this) {
            self::OnRadar => 0,
            self::Normal => 1,
            self::Someday => 2,
        };
    }
}
