<?php

declare(strict_types=1);

namespace App\Genealogy\Layout;

use App\Genealogy\MarriageStatus;

/**
 * How a connection is drawn: a plain line, or the broken line of a couple
 * who divorced, or the dotted one of partners who never married.
 *
 * @author Mariusz Waloszczyk
 */
enum LineStyle: string
{
    case Solid = 'solid';
    case Dashed = 'dashed';
    case Dotted = 'dotted';

    public static function of(MarriageStatus $status): self
    {
        return match ($status) {
            MarriageStatus::Married => self::Solid,
            MarriageStatus::Divorced => self::Dashed,
            MarriageStatus::Partners => self::Dotted,
        };
    }
}
