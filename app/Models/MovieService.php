<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A streaming service available in the country (a TMDB watch provider); the ones the
 * household subscribes to are ticked.
 *
 * @property int $id
 * @property int $provider_id
 * @property string $name
 * @property string|null $logo_path
 * @property int $priority
 * @property bool $subscribed
 *
 * @author Mariusz Waloszczyk
 */
#[Fillable(['provider_id', 'name', 'logo_path', 'priority', 'subscribed'])]
class MovieService extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['provider_id' => 'integer', 'priority' => 'integer', 'subscribed' => 'boolean'];
    }

    /**
     * TMDB provider ids of the services the household subscribes to.
     *
     * @return list<int>
     */
    public static function subscribedIds(): array
    {
        return array_values(array_map(
            intval(...),
            self::query()->where('subscribed', true)->pluck('provider_id')->all(),
        ));
    }
}
