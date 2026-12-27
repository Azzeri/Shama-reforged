<?php

namespace App\Movies;

/**
 * Ways a title can be watched at a streaming service. The values are the keys of the TMDB answer.
 *
 * @author Mariusz Waloszczyk
 */
enum ProviderKind: string
{
    case Subscription = 'flatrate';
    case Free = 'free';
    case Ads = 'ads';
    case Rent = 'rent';
    case Buy = 'buy';

    public function label(): string
    {
        return match ($this) {
            self::Subscription => __('Subscription'),
            self::Free => __('Free'),
            self::Ads => __('With ads'),
            self::Rent => __('Rent'),
            self::Buy => __('Buy'),
        };
    }
}
