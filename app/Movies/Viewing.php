<?php

namespace App\Movies;

use App\Models\MovieTitle;
use Illuminate\Support\Facades\Date;

/**
 * What the viewers do with a library title: where each of them stands and how they rate it.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Viewing
{
    public const MIN_RATING = 1;

    public const MAX_RATING = 10;

    /**
     * Puts the title on a shelf: both viewers' states at once.
     */
    public function shelve(MovieTitle $title, Shelf $shelf): void
    {
        [$me, $partner] = $shelf->states();
        $this->save($title, $me, $partner);
    }

    /**
     * Sets one viewer's state; no state means the viewer has not decided.
     */
    public function setState(MovieTitle $title, Viewer $viewer, ?ViewerState $state): void
    {
        $this->save(
            $title,
            $viewer === Viewer::Me ? $state : $title->state_me,
            $viewer === Viewer::Partner ? $state : $title->state_partner,
        );
    }

    /**
     * Gives a viewer's rating; the rating already given, given again, is taken back.
     * A score outside the scale is refused.
     */
    public function rate(MovieTitle $title, Viewer $viewer, int $score): bool
    {
        if ($score < self::MIN_RATING || $score > self::MAX_RATING) {
            return false;
        }
        $title->update([$viewer->ratingColumn() => $title->ownRating($viewer) === $score ? null : $score]);

        return true;
    }

    /**
     * A title that has just been watched gets today as its day, unless a day is already set.
     */
    private function save(MovieTitle $title, ?ViewerState $me, ?ViewerState $partner): void
    {
        $becameWatched = in_array(ViewerState::Watched, [$me, $partner], true)
            && ! in_array(ViewerState::Watched, [$title->state_me, $title->state_partner], true);
        $title->state_me = $me;
        $title->state_partner = $partner;
        if ($becameWatched && $title->watched_on === null) {
            $title->watched_on = Date::today();
        }
        $title->save();
    }
}
