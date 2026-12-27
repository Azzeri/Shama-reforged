<?php

namespace App\Movies;

/**
 * Sections of the films and series recommendations page.
 *
 * @author Mariusz Waloszczyk
 */
enum RecommendationSection: string
{
    case ForYou = 'for_you';
    case NewReleases = 'new';
    case Upcoming = 'upcoming';
    case Classics = 'classics';

    public function label(): string
    {
        return match ($this) {
            self::ForYou => __('May interest you'),
            self::NewReleases => __('New releases'),
            self::Upcoming => __('Upcoming'),
            self::Classics => __('Classics'),
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::ForYou => __('Similar to the titles you rated highly and the ones waiting to be watched.'),
            self::NewReleases => __('Films in cinemas now and series with new episodes, well rated.'),
            self::Upcoming => __('Films with a release date ahead.'),
            self::Classics => __('Films and series at least twenty years old that many people rate highly.'),
        };
    }
}
