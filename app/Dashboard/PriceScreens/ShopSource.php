<?php

declare(strict_types=1);

namespace App\Dashboard\PriceScreens;

/**
 * Where the prices of a shop come from.
 *
 * @author Mariusz Waloszczyk
 */
enum ShopSource: string
{
    case Itad = 'itad';
    case Eneba = 'eneba';
}
