<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A library title seen on a subscribed service. The row lives as long as the title stays
 * there, so a title that leaves and comes back counts as a new appearance. Announced rows
 * were reported as "new in your subscriptions"; dismissed ones no longer show on the library.
 *
 * @property int $id
 * @property int $movie_title_id
 * @property int $provider_id
 * @property string $provider_name
 * @property Carbon|null $announced_at
 * @property Carbon|null $dismissed_at
 * @property Carbon|null $created_at
 * @property-read MovieTitle $title
 *
 * @author Mariusz Waloszczyk
 */
#[Fillable(['movie_title_id', 'provider_id', 'provider_name', 'announced_at', 'dismissed_at'])]
class MovieAvailability extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['provider_id' => 'integer', 'announced_at' => 'datetime', 'dismissed_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<MovieTitle, $this>
     */
    public function title(): BelongsTo
    {
        return $this->belongsTo(MovieTitle::class, 'movie_title_id');
    }
}
