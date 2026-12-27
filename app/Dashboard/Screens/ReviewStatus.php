<?php

declare(strict_types=1);

namespace App\Dashboard\Screens;

use App\Dashboard\Game\Status;

/**
 * Display names of game statuses on the trophies, recommendations and data review screens.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class ReviewStatus
{
    public static function label(string $status): string
    {
        return match (Status::tryFrom($status)) {
            Status::ToPlay => __('To play'),
            Status::Finished => __('Finished'),
            Status::Endless => __('Endless'),
            Status::Dropped => __('Dropped'),
            Status::ToCheck => __('To check'),
            Status::ToBuy => __('To buy'),
            Status::NotWorth => __('Not worth it'),
            null => $status,
        };
    }
}
