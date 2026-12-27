<?php

declare(strict_types=1);

namespace App\Dashboard\Igdb;

/** Wyszukiwanie gier i dane gry z IGDB w kształcie formularza aplikacji */
final readonly class IgdbGames
{
    private const PC = 6;

    private const STEAM = 1;

    private const FULL_RELEASE = 6;

    /** Alfa, beta, offline, anulowane */
    private const SKIPPED_STATUSES = [1, 2, 4, 5];

    /** Gra główna, rozszerzenia samodzielne, remake/remaster, wersja rozszerzona, port */
    private const GAME_TYPES = '0,2,4,8,9,10,11';

    private const KIND = [2 => 'rozszerzenie', 4 => 'samodzielne rozszerzenie', 8 => 'remake', 9 => 'remaster', 10 => 'wersja rozszerzona', 11 => 'port'];

    /** Ocena krytyków liczy się od tylu recenzji */
    private const MIN_CRITICS = 3;

    private const IMAGE = 'https://images.igdb.com/igdb/image/upload/%s/%s.jpg';

    public function __construct(private IgdbClient $client) {}

    /** @return list<array<string, mixed>> */
    public function search(string $query): array
    {
        $q = str_replace(['\\', '"'], ['', ''], trim($query));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $rows = $this->client->query('games', sprintf(
            'search "%s"; fields name,first_release_date,total_rating_count,cover.image_id,game_type,version_parent,version_title,'
            .'involved_companies.company.name,involved_companies.developer;'
            .' where game_type = (%s) & (platforms = (%d) | platforms = null); limit 20;',
            $q,
            self::GAME_TYPES,
            self::PC,
        ));

        $needle = mb_strtolower($q);
        $score = static function (array $g) use ($needle): array {
            $name = mb_strtolower($g['name']);

            return [$name === $needle ? 0 : (str_starts_with($name, $needle) ? 1 : 2), -($g['total_rating_count'] ?? 0)];
        };
        usort($rows, static fn (array $a, array $b): int => $score($a) <=> $score($b));
        $rows = array_slice($rows, 0, 12);

        return array_map(fn (array $g): array => [
            'igdbId' => $g['id'],
            'title' => $g['name'],
            'year' => isset($g['first_release_date']) ? (int) gmdate('Y', $g['first_release_date']) : null,
            'developer' => $this->companies($g, 'developer')[0] ?? null,
            'coverThumb' => isset($g['cover']['image_id']) ? sprintf(self::IMAGE, 't_cover_small_2x', $g['cover']['image_id']) : null,
            'kind' => isset($g['version_parent']) ? 'edycja' : (self::KIND[$g['game_type'] ?? 0] ?? null),
        ], $rows);
    }

    /** @return array<string, mixed>|null dane gry do formularza (i do późniejszego porównania z bazą gier) */
    public function details(int $igdbId): ?array
    {
        return $this->detailsMany([$igdbId])[$igdbId] ?? null;
    }

    /**
     * Dane wielu gier naraz (do 500 – limit IGDB), razem z oceną krytyków i czasami przejścia.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    public function detailsMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $list = implode(',', array_map('intval', $ids));
        $rows = $this->client->query('games', sprintf(
            'fields name,first_release_date,cover.image_id,artworks.image_id,screenshots.image_id,genres.name,themes.name,'
            .'release_dates.date,release_dates.platform,release_dates.date_format,release_dates.y,release_dates.m,release_dates.status,'
            .'involved_companies.company.name,involved_companies.company.country,involved_companies.developer,'
            .'involved_companies.publisher,external_games.uid,external_games.external_game_source,'
            .'aggregated_rating,aggregated_rating_count;'
            .' where id = (%s); limit 500;',
            $list,
        ));
        $times = [];
        foreach ($this->client->query('game_time_to_beats', sprintf(
            'fields game_id,hastily,normally,completely; where game_id = (%s); limit 500;',
            $list,
        )) as $t) {
            $times[$t['game_id']] = $t;
        }
        $out = [];
        foreach ($rows as $g) {
            $out[$g['id']] = $this->map($g, $times[$g['id']] ?? []);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $g
     * @param  array<string, mixed>  $time
     * @return array<string, mixed>
     */
    private function map(array $g, array $time): array
    {
        $steam = array_values(array_filter(
            $g['external_games'] ?? [],
            static fn (array $e): bool => ($e['external_game_source'] ?? null) === self::STEAM,
        ));
        $hero = $g['artworks'][0]['image_id'] ?? $g['screenshots'][0]['image_id'] ?? null;
        $hours = static fn (?int $seconds): ?float => $seconds ? round($seconds / 1800) / 2 : null;

        return [
            'igdbId' => $g['id'],
            'title' => $g['name'],
            'developer' => implode(', ', $this->companies($g, 'developer')) ?: null,
            'publisher' => implode(', ', $this->companies($g, 'publisher')) ?: null,
            'country' => Countries::name($this->developerCountry($g)),
            'releaseDate' => $this->pcReleaseDate($g),
            'genres' => GenreMap::map(array_merge(array_column($g['genres'] ?? [], 'name'), array_column($g['themes'] ?? [], 'name'))),
            'coverSource' => isset($g['cover']['image_id']) ? sprintf(self::IMAGE, 't_cover_big_2x', $g['cover']['image_id']) : null,
            'heroSource' => $hero !== null ? sprintf(self::IMAGE, 't_1080p', $hero) : null,
            'steamAppId' => $steam[0]['uid'] ?? null,
            'criticScore' => ($g['aggregated_rating_count'] ?? 0) >= self::MIN_CRITICS ? (int) round($g['aggregated_rating']) : null,
            'timeMain' => $hours($time['hastily'] ?? null),
            'timeExtra' => $hours($time['normally'] ?? null),
            'timeComplete' => $hours($time['completely'] ?? null),
        ];
    }

    /**
     * DLC, dodatki i pakiety gry (bez modów, aktualizacji i samodzielnych rozszerzeń – to osobne gry)
     *
     * @return list<array{igdbId: int, title: string, kind: ?string, imageUrl: ?string, releaseDate: ?string}>
     */
    public function dlcs(int $igdbId): array
    {
        $rows = $this->client->query('games', sprintf(
            'fields name,game_type,first_release_date,cover.image_id,artworks.image_id,screenshots.image_id;'
            .' where parent_game = %d & game_type = (1,2,13); limit 100; sort first_release_date asc;',
            $igdbId,
        ));
        $kinds = [1 => 'DLC', 2 => 'Dodatek', 13 => 'Pakiet'];

        return array_map(function (array $g) use ($kinds): array {
            $wide = $g['artworks'][0]['image_id'] ?? $g['screenshots'][0]['image_id'] ?? null;

            return [
                'igdbId' => $g['id'],
                'title' => $g['name'],
                'kind' => $kinds[$g['game_type'] ?? 1] ?? null,
                'imageUrl' => $wide !== null ? sprintf(self::IMAGE, 't_screenshot_med', $wide)
                    : (isset($g['cover']['image_id']) ? sprintf(self::IMAGE, 't_cover_small', $g['cover']['image_id']) : null),
                'releaseDate' => isset($g['first_release_date']) ? gmdate('Y-m-d', $g['first_release_date']) : null,
            ];
        }, $rows);
    }

    /** @return list<string> */
    private function companies(array $game, string $role): array
    {
        $out = [];
        foreach ($game['involved_companies'] ?? [] as $ic) {
            if (($ic[$role] ?? false) && isset($ic['company']['name'])) {
                $out[] = $ic['company']['name'];
            }
        }

        return array_values(array_unique($out));
    }

    private function developerCountry(array $game): ?int
    {
        foreach ($game['involved_companies'] ?? [] as $ic) {
            if (($ic['developer'] ?? false) && isset($ic['company']['country'])) {
                return (int) $ic['company']['country'];
            }
        }

        return null;
    }

    /**
     * Data premiery na PC z dokładnością podaną przez IGDB (dzień / miesiąc / rok); TBD = brak daty.
     * Pełna premiera ma pierwszeństwo przed wczesnym dostępem; alfa, beta, anulowane i offline się nie liczą.
     */
    private function pcReleaseDate(array $game): ?string
    {
        $pc = array_filter(
            $game['release_dates'] ?? [],
            static fn (array $r): bool => ($r['platform'] ?? null) === self::PC && ! in_array($r['status'] ?? null, self::SKIPPED_STATUSES, true),
        );
        $full = array_filter($pc, static fn (array $r): bool => ($r['status'] ?? self::FULL_RELEASE) === self::FULL_RELEASE);
        if ($full !== []) {
            $pc = $full;
        }
        if ($pc === []) {
            return isset($game['first_release_date']) && empty($game['release_dates'])
                ? gmdate('Y-m-d', $game['first_release_date']) : null;
        }
        usort($pc, static fn (array $a, array $b): int => ($a['date'] ?? PHP_INT_MAX) <=> ($b['date'] ?? PHP_INT_MAX));
        $r = $pc[0];
        $format = $r['date_format'] ?? 0;

        return match (true) {
            $format === 7 || ! isset($r['y']) => null,
            $format === 0 && isset($r['date']) => gmdate('Y-m-d', $r['date']),
            $format === 1 && isset($r['m']) => sprintf('%04d-%02d', $r['y'], $r['m']),
            default => sprintf('%04d', $r['y']),
        };
    }
}
