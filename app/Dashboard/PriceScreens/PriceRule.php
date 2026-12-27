<?php

declare(strict_types=1);

namespace App\Dashboard\PriceScreens;

/**
 * Deal threshold rules, as stored by the price settings and price items.
 *
 * @author Mariusz Waloszczyk
 */
enum PriceRule: string
{
    case Percent = 'pct';
    case HistoryLow = 'low';
    case Amount = 'amt';
}
