<?php

namespace App\Movies\Omdb;

use App\Movies\RatingSource;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Reads ratings from OMDb by IMDb id: IMDb, Rotten Tomatoes and Metacritic. The service is
 * optional: without a key, on an error or for an unknown title there are simply no ratings.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class OmdbClient
{
    private const URL = 'https://www.omdbapi.com/';

    private const TIMEOUT = 10;

    private const FOUND = 'True';

    private const SOURCES = [
        'Internet Movie Database' => RatingSource::Imdb,
        'Rotten Tomatoes' => RatingSource::RottenTomatoes,
        'Metacritic' => RatingSource::Metacritic,
    ];

    /**
     * Constructor
     */
    public function __construct(
        #[Config('movies.omdb_api_key')] private ?string $key,
    ) {}

    public function configured(): bool
    {
        return $this->key !== null && trim($this->key) !== '';
    }

    /**
     * Ratings by source ({@see RatingSource} values as keys); a source without data is left out.
     * Null means OMDb could not be asked, so ratings fetched earlier should be kept.
     *
     * @return array<string, float|int>|null
     */
    public function ratings(string $imdbId): ?array
    {
        if (! $this->configured()) {
            return null;
        }

        try {
            $response = Http::timeout(self::TIMEOUT)->acceptJson()
                ->get(self::URL, ['apikey' => trim((string) $this->key), 'i' => $imdbId]);
        } catch (ConnectionException) {
            return null;
        }
        $data = $response->json();
        if (! $response->successful() || ! is_array($data) || ($data['Response'] ?? null) !== self::FOUND) {
            return null;
        }

        $ratings = [];
        foreach ($data['Ratings'] ?? [] as $rating) {
            $source = self::SOURCES[$rating['Source'] ?? ''] ?? null;
            $value = $this->number($rating['Value'] ?? null);
            if ($source !== null && $value !== null) {
                $ratings[$source->value] = $source === RatingSource::Imdb ? $value : (int) round($value);
            }
        }
        $ratings[RatingSource::Imdb->value] ??= $this->number($data['imdbRating'] ?? null);
        $ratings[RatingSource::Metacritic->value] ??= $this->number($data['Metascore'] ?? null);

        return array_filter($ratings, static fn (float|int|null $value): bool => $value !== null);
    }

    /**
     * The leading number of "8.8/10", "87%", "74/100" or "8.8"; OMDb writes "N/A" for no data.
     */
    private function number(mixed $value): ?float
    {
        return is_string($value) && preg_match('/^\d+(\.\d+)?/', $value, $match) === 1 ? (float) $match[0] : null;
    }
}
