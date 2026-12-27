<?php

namespace App\Models;

use App\Movies\MediaType;
use App\Movies\RecommendationSection;
use App\Movies\Trailer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A cached suggestion of the films and series recommendations page.
 *
 * @property int $id
 * @property int $tmdb_id
 * @property MediaType $media_type
 * @property RecommendationSection $section
 * @property float $score
 * @property string $title
 * @property Carbon|null $release_date
 * @property string|null $poster_path
 * @property string|null $overview
 * @property float|null $rating
 * @property array{watched?: list<string>, wanted?: list<string>}|null $seeds
 * @property list<array{id: int, name: string, logo: string|null}>|null $providers
 * @property Carbon $computed_at
 *
 * @author Mariusz Waloszczyk
 */
#[Fillable([
    'tmdb_id', 'media_type', 'section', 'score', 'title', 'release_date', 'poster_path', 'overview', 'rating',
    'seeds', 'providers', 'computed_at',
])]
class MovieRecommendation extends Model
{
    public const SEEDS_WATCHED = 'watched';

    public const SEEDS_WANTED = 'wanted';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'media_type' => MediaType::class,
            'section' => RecommendationSection::class,
            'release_date' => 'date',
            'score' => 'float',
            'rating' => 'float',
            'seeds' => 'array',
            'providers' => 'array',
            'computed_at' => 'datetime',
        ];
    }

    /**
     * Subscription services that have the title, limited to the given provider ids.
     *
     * @param  list<int>  $providerIds
     * @return list<array{id: int, name: string, logo: string|null}>
     */
    public function subscriptionServices(array $providerIds): array
    {
        return array_values(array_filter(
            $this->providers ?? [],
            static fn (array $service): bool => in_array($service['id'], $providerIds, true),
        ));
    }

    /**
     * Suggestions keep no trailer of their own: the link searches YouTube for one.
     */
    public function trailerUrl(): string
    {
        return Trailer::url(null, $this->title, $this->release_date?->year);
    }

    /**
     * Identifies the title across both TMDB number ranges, e.g. "movie-603".
     */
    public function reference(): string
    {
        return $this->media_type->value.'-'.$this->tmdb_id;
    }
}
