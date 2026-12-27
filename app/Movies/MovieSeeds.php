<?php

namespace App\Movies;

use App\Models\MovieRecommendation;

/**
 * Words for why a title is suggested, from the library titles that led to it.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class MovieSeeds
{
    /**
     * @param  array<string, list<string>>|null  $seeds
     * @return list<string>
     */
    public static function reasons(?array $seeds): array
    {
        $reasons = [];
        if (($seeds[MovieRecommendation::SEEDS_WATCHED] ?? []) !== []) {
            $reasons[] = __('because you watched: :titles', [
                'titles' => implode(', ', $seeds[MovieRecommendation::SEEDS_WATCHED]),
            ]);
        }
        if (($seeds[MovieRecommendation::SEEDS_WANTED] ?? []) !== []) {
            $reasons[] = __('because you want to watch: :titles', [
                'titles' => implode(', ', $seeds[MovieRecommendation::SEEDS_WANTED]),
            ]);
        }

        return $reasons;
    }
}
