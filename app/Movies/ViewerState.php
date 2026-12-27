<?php

namespace App\Movies;

/**
 * What one viewer has to do with a title. No state at all means the viewer has not decided.
 *
 * @author Mariusz Waloszczyk
 */
enum ViewerState: string
{
    case Wants = 'wants';
    case Watched = 'watched';

    public function label(): string
    {
        return match ($this) {
            self::Wants => __('Wants to watch'),
            self::Watched => __('Has watched'),
        };
    }
}
