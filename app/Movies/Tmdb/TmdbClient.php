<?php

namespace App\Movies\Tmdb;

use App\Movies\MediaType;
use App\Movies\MovieSourceUnavailable;
use App\Movies\ProviderKind;
use App\Movies\TitleDetails;
use App\Movies\TitleSummary;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Reads The Movie Database (TMDB, API version 3): search, title details with the places
 * to watch, similar titles, the lists of current, upcoming and classic titles and the
 * streaming services of the country.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class TmdbClient
{
    private const BASE_URL = 'https://api.themoviedb.org/3';

    private const TIMEOUT = 10;

    private const APPENDED = 'external_ids,watch/providers,videos,credits';

    private const DIRECTOR = 'Director';

    private const CAST_SIZE = 5;

    private const VIDEO_LANGUAGES = ['pl', 'en'];

    private const VIDEO_SITE = 'YouTube';

    private const VIDEO_TYPES = ['Trailer', 'Teaser'];

    private const FALLBACK_LANGUAGE = 'en-US';

    private const LIST_PAGES = 2;

    private const POOL_SIZE = 10;

    /**
     * Constructor
     */
    public function __construct(
        #[Config('movies.tmdb_api_key')] private ?string $key,
        #[Config('movies.language')] private string $language,
        #[Config('movies.region')] private string $region,
    ) {}

    public function configured(): bool
    {
        return $this->key !== null && trim($this->key) !== '';
    }

    /**
     * Films and series matching the text, in the order TMDB gives them (people are left out).
     *
     * @return list<TitleSummary>
     */
    public function search(string $query): array
    {
        $rows = $this->get('search/multi', ['query' => $query, 'include_adult' => 'false'])['results'] ?? [];
        $found = [];
        foreach ($rows as $row) {
            $type = MediaType::tryFrom((string) ($row['media_type'] ?? ''));
            if ($type !== null) {
                $found[] = TitleSummary::fromTmdb($row, $type);
            }
        }

        return $found;
    }

    public function details(MediaType $type, int $tmdbId): TitleDetails
    {
        $path = $type->value.'/'.$tmdbId;
        $row = $this->get($path, [
            'append_to_response' => self::APPENDED,
            'include_video_language' => implode(',', [...self::VIDEO_LANGUAGES, 'null']),
        ]);
        if (trim((string) ($row['overview'] ?? '')) === '') {
            $row['overview'] = $this->get($path, [], self::FALLBACK_LANGUAGE)['overview'] ?? null;
        }
        $series = $type === MediaType::Series;

        return new TitleDetails(
            summary: TitleSummary::fromTmdb($row, $type),
            imdbId: $this->imdbId($row),
            genres: array_values(array_filter(array_column($row['genres'] ?? [], 'name'), is_string(...))),
            runtime: $series ? null : $this->positive($row['runtime'] ?? null),
            seasons: $series ? $this->positive($row['number_of_seasons'] ?? null) : null,
            episodes: $series ? $this->positive($row['number_of_episodes'] ?? null) : null,
            providers: $this->providers($row['watch/providers']['results'][$this->region] ?? []),
            trailerKey: $this->trailerKey($row['videos']['results'] ?? []),
            directors: $series
                ? $this->names($row['created_by'] ?? [])
                : $this->names(array_filter(
                    $row['credits']['crew'] ?? [],
                    static fn (array $member): bool => ($member['job'] ?? null) === self::DIRECTOR,
                )),
            cast: array_slice($this->names($this->billed($row['credits']['cast'] ?? [])), 0, self::CAST_SIZE),
        );
    }

    /**
     * Titles TMDB recommends to people who liked the given one.
     *
     * @return list<TitleSummary>
     */
    public function recommendations(MediaType $type, int $tmdbId): array
    {
        return $this->titles($type->value.'/'.$tmdbId.'/recommendations', $type);
    }

    /**
     * @return list<TitleSummary>
     */
    public function nowPlaying(): array
    {
        return $this->titles('movie/now_playing', MediaType::Movie, ['region' => $this->region], self::LIST_PAGES);
    }

    /**
     * @return list<TitleSummary>
     */
    public function upcoming(): array
    {
        return $this->titles('movie/upcoming', MediaType::Movie, ['region' => $this->region], self::LIST_PAGES);
    }

    /**
     * @return list<TitleSummary>
     */
    public function onTheAir(): array
    {
        return $this->titles('tv/on_the_air', MediaType::Series, [], self::LIST_PAGES);
    }

    /**
     * The best rated titles released up to the given day (Y-m-d) that enough people voted on.
     *
     * @return list<TitleSummary>
     */
    public function classics(MediaType $type, string $releasedBy, float $minRating, int $minVotes, int $pages): array
    {
        $dateFilter = $type === MediaType::Series ? 'first_air_date.lte' : 'primary_release_date.lte';

        return $this->titles('discover/'.$type->value, $type, [
            'sort_by' => 'vote_average.desc',
            'vote_average.gte' => (string) $minRating,
            'vote_count.gte' => (string) $minVotes,
            $dateFilter => $releasedBy,
            'include_adult' => 'false',
        ], $pages);
    }

    /**
     * Streaming services of the country, for films and series together, in TMDB's order.
     *
     * @return list<array{id: int, name: string, logo: string|null, priority: int}>
     */
    public function services(): array
    {
        $services = [];
        foreach (MediaType::cases() as $type) {
            $rows = $this->get('watch/providers/'.$type->value, ['watch_region' => $this->region])['results'] ?? [];
            foreach ($rows as $row) {
                $id = (int) ($row['provider_id'] ?? 0);
                if ($id > 0 && ! isset($services[$id])) {
                    $services[$id] = [
                        'id' => $id,
                        'name' => (string) ($row['provider_name'] ?? ''),
                        'logo' => $row['logo_path'] ?? null,
                        'priority' => (int) ($row['display_priorities'][$this->region]
                            ?? $row['display_priority']
                            ?? 0),
                    ];
                }
            }
        }
        usort(
            $services,
            static fn (array $a, array $b): int => [$a['priority'], $a['name']] <=> [$b['priority'], $b['name']],
        );

        return $services;
    }

    /**
     * Subscription services of the country for many titles at once, by title reference.
     * The questions go out a few at a time; a title whose answer fails is just left out.
     *
     * @param  list<TitleSummary>  $titles
     * @return array<string, list<array{id: int, name: string, logo: string|null}>>
     */
    public function subscriptionServices(array $titles): array
    {
        if (! $this->configured()) {
            throw MovieSourceUnavailable::notConfigured();
        }

        $found = [];
        foreach (array_chunk($titles, self::POOL_SIZE) as $chunk) {
            $responses = Http::pool(fn (Pool $pool): array => array_map(
                fn (TitleSummary $title) => $this->prepare($pool->as($title->reference()))
                    ->get($title->type->value.'/'.$title->tmdbId.'/watch/providers'),
                $chunk,
            ));
            foreach ($responses as $reference => $response) {
                if ($response instanceof Response && $response->successful()) {
                    $country = $response->json('results.'.$this->region) ?? [];
                    $found[(string) $reference] = $this->providers($country)[ProviderKind::Subscription->value];
                }
            }
        }

        return $found;
    }

    /**
     * @param  array<string, string>  $query
     * @return list<TitleSummary>
     */
    private function titles(string $path, MediaType $type, array $query = [], int $pages = 1): array
    {
        $titles = [];
        for ($page = 1; $page <= $pages; $page++) {
            $answer = $this->get($path, $query + ['page' => (string) $page]);
            foreach ($answer['results'] ?? [] as $row) {
                $titles[] = TitleSummary::fromTmdb($row, $type);
            }
            if ($page >= (int) ($answer['total_pages'] ?? 1)) {
                break;
            }
        }

        return $titles;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function imdbId(array $row): ?string
    {
        $id = $row['imdb_id'] ?? $row['external_ids']['imdb_id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $people
     * @return list<string>
     */
    private function names(array $people): array
    {
        $names = array_filter(array_column($people, 'name'), static fn (mixed $name): bool => is_string($name)
            && $name !== '');

        return array_values(array_unique($names));
    }

    /**
     * The cast in billing order.
     *
     * @param  list<array<string, mixed>>  $cast
     * @return list<array<string, mixed>>
     */
    private function billed(array $cast): array
    {
        usort(
            $cast,
            static fn (array $a, array $b): int => ($a['order'] ?? PHP_INT_MAX) <=> ($b['order'] ?? PHP_INT_MAX),
        );

        return $cast;
    }

    /**
     * YouTube key of the best video: a trailer before a teaser, Polish before English before
     * any other language, an official one before the others.
     *
     * @param  list<array<string, mixed>>  $videos
     */
    private function trailerKey(array $videos): ?string
    {
        $rank = static function (array $video): array {
            $language = array_search($video['iso_639_1'] ?? null, self::VIDEO_LANGUAGES, true);

            return [
                array_search($video['type'] ?? null, self::VIDEO_TYPES, true),
                $language === false ? count(self::VIDEO_LANGUAGES) : $language,
                ($video['official'] ?? false) ? 0 : 1,
            ];
        };
        $videos = array_values(array_filter($videos, static fn (array $video): bool => ($video['site'] ?? null)
            === self::VIDEO_SITE
            && in_array($video['type'] ?? null, self::VIDEO_TYPES, true)
            && is_string($video['key'] ?? null)
            && $video['key'] !== ''));
        usort($videos, static fn (array $a, array $b): int => $rank($a) <=> $rank($b));

        return $videos[0]['key'] ?? null;
    }

    /**
     * The services of one country, by kind and in the order TMDB shows them.
     *
     * @param  array<string, mixed>  $country
     * @return array<string, mixed>
     */
    private function providers(array $country): array
    {
        $providers = ['link' => $country['link'] ?? null];
        foreach (ProviderKind::cases() as $kind) {
            $services = $country[$kind->value] ?? [];
            usort($services, static fn (array $a, array $b): int => ($a['display_priority'] ?? 0)
                <=> ($b['display_priority'] ?? 0));
            $providers[$kind->value] = array_map(static fn (array $service): array => [
                'id' => (int) ($service['provider_id'] ?? 0),
                'name' => (string) ($service['provider_name'] ?? ''),
                'logo' => $service['logo_path'] ?? null,
            ], $services);
        }

        return $providers;
    }

    private function positive(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = [], ?string $language = null): array
    {
        if (! $this->configured()) {
            throw MovieSourceUnavailable::notConfigured();
        }

        try {
            $response = $this->prepare(Http::acceptJson())
                ->get($path, $query + ['language' => $language ?? $this->language]);
        } catch (ConnectionException) {
            throw MovieSourceUnavailable::failed();
        }
        if (! $response->successful() || ! is_array($response->json())) {
            throw MovieSourceUnavailable::failed($response->status());
        }

        return $response->json();
    }

    /**
     * The v4 read access token (a long JWT) goes into the Authorization header,
     * the short v3 key into the "api_key" parameter.
     */
    private function prepare(PendingRequest $request): PendingRequest
    {
        $key = trim((string) $this->key);
        $request = $request->baseUrl(self::BASE_URL)->timeout(self::TIMEOUT);

        return str_contains($key, '.')
            ? $request->withToken($key)
            : $request->withQueryParameters(['api_key' => $key]);
    }
}
