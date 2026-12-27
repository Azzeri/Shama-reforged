<?php

namespace App\Models;

use App\Movies\MediaType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A title dismissed from the recommendations: it does not come back until it is restored.
 *
 * @property int $id
 * @property int $tmdb_id
 * @property MediaType $media_type
 * @property string $title
 * @property Carbon|null $created_at
 *
 * @author Mariusz Waloszczyk
 */
#[Fillable(['tmdb_id', 'media_type', 'title'])]
class MovieDismissal extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['media_type' => MediaType::class];
    }
}
