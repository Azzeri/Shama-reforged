<?php

declare(strict_types=1);

namespace App\Dashboard\PriceScreens;

/**
 * Sort orders of the price list.
 *
 * @author Mariusz Waloszczyk
 */
enum PriceSort: string
{
    case Standard = 'default';
    case Title = 'title';
    case Price = 'price';
    case Cut = 'cut';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::Standard => __('Deals first, then by priority'),
            self::Title => __('By title'),
            self::Price => __('By price'),
            self::Cut => __('By discount'),
            self::Low => __('By history low'),
        };
    }
}
