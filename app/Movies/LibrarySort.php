<?php

namespace App\Movies;

use App\Models\MovieTitle;
use Illuminate\Support\Collection;

/**
 * Orders of the library list.
 *
 * @author Mariusz Waloszczyk
 */
enum LibrarySort: string
{
    case Added = 'added';
    case Title = 'title';
    case Year = 'year';
    case OwnRating = 'own';
    case ExternalRating = 'external';

    public function label(): string
    {
        return match ($this) {
            self::Added => __('Recently added'),
            self::Title => __('Title'),
            self::Year => __('Year'),
            self::OwnRating => __('Our rating'),
            self::ExternalRating => __('TMDB rating'),
        };
    }

    /**
     * Titles without the value the order looks at go to the end.
     *
     * @param  Collection<int, MovieTitle>  $titles
     * @return Collection<int, MovieTitle>
     */
    public function apply(Collection $titles): Collection
    {
        return match ($this) {
            self::Added => $titles->sortByDesc(
                static fn (MovieTitle $title): array => [$title->created_at, $title->id],
            ),
            self::Title => $titles->sortBy(static fn (MovieTitle $title): string => mb_strtolower($title->title)),
            self::Year => $titles->sortByDesc(static fn (MovieTitle $title): string => (string) $title->release_date),
            self::OwnRating => $titles->sortByDesc(static fn (MovieTitle $title): float => $title->ownAverage() ?? -1),
            self::ExternalRating => $titles->sortByDesc(
                static fn (MovieTitle $title): float => (float) ($title->externalRating(RatingSource::Tmdb) ?? -1),
            ),
        };
    }
}
