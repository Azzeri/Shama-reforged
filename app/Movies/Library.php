<?php

namespace App\Movies;

use App\Models\MovieRecommendation;
use App\Models\MovieTitle;
use App\Movies\Omdb\OmdbClient;
use App\Movies\Tmdb\TmdbClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/**
 * Puts titles into the shared library and keeps their data from the outside services fresh.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Library
{
    private const PREVIEW_CACHE = 'movies.preview.';

    /**
     * Constructor
     */
    public function __construct(
        private TmdbClient $tmdb,
        private OmdbClient $omdb,
        private SubscriptionWatch $watch,
    ) {}

    public function find(MediaType $type, int $tmdbId): ?MovieTitle
    {
        return MovieTitle::query()->where('tmdb_id', $tmdbId)->where('media_type', $type)->first();
    }

    /**
     * Adds a title with everything the film database knows about it and puts it on the shelf.
     *
     * @throws TitleAlreadyInLibrary
     * @throws MovieSourceUnavailable
     */
    public function add(MediaType $type, int $tmdbId, Shelf $shelf): MovieTitle
    {
        $existing = $this->find($type, $tmdbId);
        if ($existing !== null) {
            throw TitleAlreadyInLibrary::for($existing);
        }

        [$me, $partner] = $shelf->states();
        $title = new MovieTitle([
            'tmdb_id' => $tmdbId,
            'media_type' => $type,
            Viewer::Me->stateColumn() => $me,
            Viewer::Partner->stateColumn() => $partner,
        ]);
        $this->refresh($title);

        return $title;
    }

    /**
     * Adds a suggested title at once, from what the suggestion itself holds and without asking
     * the outside services, so that the film database being slow or down never holds the
     * viewer up. The title stays incomplete until complete() or a refresh fills in the rest.
     *
     * @throws TitleAlreadyInLibrary
     */
    public function addSuggested(MovieRecommendation $suggestion, Shelf $shelf): MovieTitle
    {
        $existing = $this->find($suggestion->media_type, $suggestion->tmdb_id);
        if ($existing !== null) {
            throw TitleAlreadyInLibrary::for($existing);
        }

        [$me, $partner] = $shelf->states();
        $title = MovieTitle::query()->create([
            'tmdb_id' => $suggestion->tmdb_id,
            'media_type' => $suggestion->media_type,
            'title' => $suggestion->title,
            'release_date' => $suggestion->release_date,
            'overview' => $suggestion->overview,
            'poster_path' => $suggestion->poster_path,
            'ratings' => $suggestion->rating === null ? [] : [RatingSource::Tmdb->value => $suggestion->rating],
            'providers' => $suggestion->providers === null
                ? null
                : [ProviderKind::Subscription->value => $suggestion->providers],
            Viewer::Me->stateColumn() => $me,
            Viewer::Partner->stateColumn() => $partner,
        ]);
        $this->watch->acknowledge($title);

        return $title;
    }

    /**
     * Fills in a title that was added without its details; a complete one is left alone.
     * When the film database cannot be asked the title stays as it is, to be tried again later.
     *
     * @return bool whether the title has its details now
     */
    public function complete(MovieTitle $title): bool
    {
        if (! $title->isIncomplete()) {
            return true;
        }

        try {
            $this->refresh($title);
        } catch (MovieSourceUnavailable) {
            return false;
        }

        return true;
    }

    /**
     * A title that is not in the library, with everything the outside services know about it,
     * for looking at before deciding. It is not saved; the answer is remembered for a day.
     *
     * @throws MovieSourceUnavailable
     */
    public function preview(MediaType $type, int $tmdbId): MovieTitle
    {
        $attributes = Cache::remember(
            self::PREVIEW_CACHE.$type->value.'-'.$tmdbId,
            Date::now()->addDay(),
            fn (): array => $this->attributes($this->tmdb->details($type, $tmdbId), []),
        );

        return new MovieTitle(['tmdb_id' => $tmdbId, 'media_type' => $type] + $attributes);
    }

    /**
     * Reads the title again: facts, people, poster, trailer, TMDB rating and where to watch from
     * TMDB, the other ratings from OMDb. Ratings OMDb gave earlier stay when it cannot be asked.
     * The services a title is on when its details are read for the first time are not news.
     *
     * @throws MovieSourceUnavailable
     */
    public function refresh(MovieTitle $title): void
    {
        $first = $title->isIncomplete();
        $details = $this->tmdb->details($title->media_type, $title->tmdb_id);

        $title->fill($this->attributes($details, $title->ratings ?? []) + ['refreshed_at' => Date::now()])->save();
        Cache::forget(self::PREVIEW_CACHE.$title->reference());
        if ($first) {
            $this->watch->acknowledge($title);
        }
    }

    /**
     * @param  array<string, float|int>  $earlierRatings
     * @return array<string, mixed>
     */
    private function attributes(TitleDetails $details, array $earlierRatings): array
    {
        $summary = $details->summary;

        return [
            'imdb_id' => $details->imdbId,
            'title' => $summary->title,
            'original_title' => $summary->originalTitle,
            'release_date' => $summary->releaseDate,
            'overview' => $summary->overview,
            'poster_path' => $summary->posterPath,
            'trailer_key' => $details->trailerKey,
            'genres' => $details->genres,
            'directors' => $details->directors,
            'cast' => $details->cast,
            'runtime' => $details->runtime,
            'seasons' => $details->seasons,
            'episodes' => $details->episodes,
            'providers' => $details->providers,
            'ratings' => $this->ratings($earlierRatings, $details),
        ];
    }

    /**
     * @param  array<string, float|int>  $earlierRatings
     * @return array<string, float|int>
     */
    private function ratings(array $earlierRatings, TitleDetails $details): array
    {
        $tmdb = RatingSource::Tmdb->value;
        $earlier = array_diff_key($earlierRatings, [$tmdb => true]);
        $fromOmdb = $details->imdbId === null ? null : $this->omdb->ratings($details->imdbId);
        $rating = $details->summary->rating;

        return ($rating === null ? [] : [$tmdb => $rating]) + ($fromOmdb ?? $earlier);
    }
}
