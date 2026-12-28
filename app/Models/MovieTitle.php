<?php

namespace App\Models;

use App\Movies\MediaType;
use App\Movies\ProviderKind;
use App\Movies\RatingSource;
use App\Movies\Shelf;
use App\Movies\Trailer;
use App\Movies\Viewer;
use App\Movies\ViewerState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A film or a series in the shared library.
 *
 * @property int $id
 * @property int $tmdb_id
 * @property MediaType $media_type
 * @property string|null $imdb_id
 * @property string $title
 * @property string|null $original_title
 * @property CarbonInterface|null $release_date
 * @property string|null $overview
 * @property string|null $poster_path
 * @property string|null $trailer_key
 * @property list<string>|null $genres
 * @property list<string>|null $directors
 * @property list<string>|null $cast
 * @property int|null $runtime
 * @property int|null $seasons
 * @property int|null $episodes
 * @property array<string, float|int>|null $ratings
 * @property array<string, mixed>|null $providers
 * @property CarbonInterface|null $refreshed_at
 * @property ViewerState|null $state_me
 * @property ViewerState|null $state_partner
 * @property CarbonInterface|null $watched_on
 * @property int|null $rating_me
 * @property int|null $rating_partner
 * @property string|null $notes
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 *
 * @author Mariusz Waloszczyk
 */
#[Fillable([
    'tmdb_id', 'media_type', 'imdb_id', 'title', 'original_title', 'release_date', 'overview', 'poster_path',
    'trailer_key', 'directors', 'cast',
    'genres', 'runtime', 'seasons', 'episodes', 'ratings', 'providers', 'refreshed_at', 'state_me', 'state_partner',
    'watched_on',
    'rating_me', 'rating_partner', 'notes',
])]
class MovieTitle extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'media_type' => MediaType::class,
            'state_me' => ViewerState::class,
            'state_partner' => ViewerState::class,
            'release_date' => 'date',
            'watched_on' => 'date',
            'refreshed_at' => 'datetime',
            'genres' => 'array',
            'directors' => 'array',
            'cast' => 'array',
            'ratings' => 'array',
            'providers' => 'array',
            'rating_me' => 'integer',
            'rating_partner' => 'integer',
        ];
    }

    public function year(): ?int
    {
        return $this->release_date?->year;
    }

    /**
     * Identifies the title across both TMDB number ranges, e.g. "movie-603".
     */
    public function reference(): string
    {
        return $this->media_type->value.'-'.$this->tmdb_id;
    }

    public function trailerUrl(): string
    {
        return Trailer::url($this->trailer_key, $this->title, $this->year());
    }

    public function state(Viewer $viewer): ?ViewerState
    {
        return $this->getAttribute($viewer->stateColumn());
    }

    /**
     * @return list<Shelf>
     */
    public function shelves(): array
    {
        return Shelf::of($this->state_me, $this->state_partner);
    }

    /**
     * Added without its details (people, running time, outside ratings, trailer, full
     * "where to watch"): they have not been read from the film database yet.
     */
    public function isIncomplete(): bool
    {
        return $this->refreshed_at === null;
    }

    /**
     * Still ahead of somebody: a viewer wants to watch it or nobody has decided yet.
     */
    public function isPending(): bool
    {
        $states = [$this->state_me, $this->state_partner];

        return in_array(ViewerState::Wants, $states, true) || $states === [null, null];
    }

    /**
     * Services that have the title in their subscription, limited to the given provider ids.
     *
     * @param  list<int>  $providerIds
     * @return list<array{id: int, name: string, logo: string|null}>
     */
    public function subscriptionServices(array $providerIds): array
    {
        return array_values(array_filter(
            $this->providers[ProviderKind::Subscription->value] ?? [],
            static fn (array $service): bool => in_array($service['id'] ?? null, $providerIds, true),
        ));
    }

    public function ownRating(Viewer $viewer): ?int
    {
        return $this->getAttribute($viewer->ratingColumn());
    }

    /**
     * Average of the ratings given so far, for sorting; null when nobody rated the title.
     */
    public function ownAverage(): ?float
    {
        $given = array_filter(
            array_map($this->ownRating(...), Viewer::cases()),
            static fn (?int $rating): bool => $rating !== null,
        );

        return $given === [] ? null : array_sum($given) / count($given);
    }

    public function externalRating(RatingSource $source): float|int|null
    {
        return $this->ratings[$source->value] ?? null;
    }
}
