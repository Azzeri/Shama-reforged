<?php

declare(strict_types=1);

namespace App\Dashboard\PriceScreens;

/**
 * How a watched item is tied to a game in the price source.
 *
 * @author Mariusz Waloszczyk
 */
enum MatchState: string
{
    case Fresh = 'new';
    case Auto = 'auto';
    case Manual = 'manual';
    case Pending = 'pending';
    case None = 'none';
}
