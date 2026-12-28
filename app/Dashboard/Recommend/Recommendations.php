<?php

declare(strict_types=1);

namespace App\Dashboard\Recommend;

use App\Dashboard\Game\Status;
use App\Dashboard\Igdb\GenreMap;
use App\Dashboard\Igdb\IgdbClient;
use App\Dashboard\Sql;
use PDO;

/**
 * Rekomendacje gier na PC z bazy gier (IGDB), w dwóch sekcjach: klasyki (starsze niż 5 lat, wysoko oceniane)
 * i nowości (ostatnie 3 miesiące i zapowiedzi na pół roku).
 * Kandydaci to „podobne gry” z IGDB dla gier, które mi się podobały, plus pule najlepiej ocenianych klasyków
 * i najbardziej oczekiwanych nowości. Punkty: podobieństwo do moich gier, gatunki, które lubię (minus te z odpuszczonych),
 * ocena albo oczekiwanie. Pomijamy gry z biblioteki (też DLC i ten sam tytuł) oraz odrzucone.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Recommendations
{
    public const CLASSICS = 'klasyki';

    public const NEW = 'nowosci';

    public const UPCOMING = 'zapowiedzi';

    private const PC = 6;

    /** Gra główna, samodzielne rozszerzenie, remake, remaster */
    private const GAME_TYPES = '0,4,8,9';

    private const CLASSIC_YEARS = 5;

    private const NEW_PAST_DAYS = 365;

    private const NEW_FUTURE_DAYS = 180;

    private const KEEP = 60;

    /** Bez niszowych gier: klasyk musi mieć tyle ocen, nowość tyle oczekujących albo ocen */
    private const MIN_CLASSIC_RATINGS = 50;

    private const MIN_HYPES = 25;

    private const MIN_NEW_RATINGS = 10;

    /** Tryby gry w IGDB: dla jednego gracza, MMO, battle royale */
    private const SINGLE_PLAYER = 1;

    private const ONLINE_ONLY = [5, 6];

    /** Gatunki i motywy z IGDB, których nie polecamy (sport, wyścigi, gry sieciowe i imprezowe) */
    private const SKIPPED_GENRES = ['Sport', 'Racing', 'MOBA', 'Quiz/Trivia', 'Party', 'Pinball'];

    /** Gatunki obecne prawie wszędzie – w uzasadnieniu tylko, gdy nie ma innych */
    private const COMMON_GENRES = ['Akcja', 'Przygodowa'];

    private const EDITION = '/[\s:\-–]+(enhanced|definitive|complete|anniversary|game of the year|goty|remastered|special|ultimate'
        .'|gold|deluxe|director\'s cut|extended|royal|redux)( edition| cut)?\b.*$/u';

    private const CHUNK = 400;

    private const IMAGE = 'https://images.igdb.com/igdb/image/upload/t_cover_big/%s.jpg';

    private const SHOT = 'https://images.igdb.com/igdb/image/upload/%s/%s.jpg';

    private const SHOTS = 8;

    private const FIELDS = 'fields name,first_release_date,cover.image_id,genres.name,themes.name,game_type,version_parent,'
        .'total_rating,total_rating_count,hypes,remasters,remakes,involved_companies.company.name,involved_companies.developer,'
        .'summary,game_modes,screenshots.image_id,artworks.image_id,videos.video_id,videos.name,collections;';

    public function __construct(private PDO $pdo, private IgdbClient $igdb) {}

    /**
     * @return array{klasyki: list<array<string, mixed>>, nowosci: list<array<string, mixed>>,
     *     zapowiedzi: list<array<string, mixed>>, computedAt: ?string}
     */
    public function list(): array
    {
        $out = [self::CLASSICS => [], self::NEW => [], self::UPCOMING => [], 'computedAt' => null];
        $rows = $this->pdo->query(
            'SELECT section, reason, data, computed_at FROM recommendations'
            .' WHERE igdb_id NOT IN (SELECT igdb_id FROM games WHERE igdb_id IS NOT NULL)'
            .' AND igdb_id NOT IN (SELECT igdb_id FROM recommendation_dismissed) ORDER BY score DESC',
        );
        foreach ($rows as $r) {
            $out[$r['section']][] = json_decode($r['data'], true) + ['reason' => $r['reason']];
            $out['computedAt'] = $r['computed_at'];
        }

        return $out;
    }

    /** @return array{klasyki: int, nowosci: int, zapowiedzi: int} */
    public function refresh(): array
    {
        $profile = $this->profile();
        $known = $this->known();
        $similar = $this->similar($profile['liked']);
        $now = time();
        $classicBefore = strtotime('-'.self::CLASSIC_YEARS.' years', $now);
        $newFrom = $now - self::NEW_PAST_DAYS * 86400;
        $newTo = $now + self::NEW_FUTURE_DAYS * 86400;

        $candidates = $this->fetch(array_keys($similar), '');
        $candidates += $this->pool(sprintf(
            'first_release_date < %d & total_rating >= 80 & total_rating_count >= 100; sort total_rating_count desc',
            $classicBefore,
        ));
        $candidates += $this->pool(sprintf(
            'first_release_date >= %d & first_release_date <= %d & total_rating >= 70 & total_rating_count >= %d;'
            .' sort total_rating_count desc',
            $newFrom,
            $now,
            self::MIN_NEW_RATINGS,
        ));
        $candidates += $this->pool(sprintf(
            'first_release_date > %d & first_release_date <= %d & hypes >= %d; sort hypes desc',
            $now,
            $newTo,
            self::MIN_HYPES,
        ));

        $scored = [self::CLASSICS => [], self::NEW => [], self::UPCOMING => []];
        foreach ($candidates as $id => $g) {
            if ($this->isKnown($g, $known) || ! self::isWanted($g) || self::isWaitingSequel($g, $known['queuedSeries'])) {
                continue;
            }
            $sim = $similar[$id] ?? null;
            $date = $g['first_release_date'] ?? null;
            $rating = $g['total_rating'] ?? null;
            $count = $g['total_rating_count'] ?? 0;
            if ($date !== null && $date < $classicBefore && $rating !== null && $rating >= 75 && $count >= self::MIN_CLASSIC_RATINGS) {
                $section = self::CLASSICS;
                $bonus = min(1.0, max(0.0, ($rating - 75) / 20)) + min(0.5, log10(max(1, $count)) / 6);
            } elseif ($date !== null && $date >= $newFrom && $date <= $now
                && ($count >= self::MIN_NEW_RATINGS && ($rating ?? 0) >= 70 || $count < 3 && ($g['hypes'] ?? 0) >= self::MIN_HYPES)) {
                $section = self::NEW;
                $bonus = min(1.0, log10(1 + $count) / 2.5) + ($count >= 3 ? min(1.0, ((int) $rating - 70) / 20) : 0);
            } elseif ($date !== null && $date > $now && $date <= $newTo && ($g['hypes'] ?? 0) >= self::MIN_HYPES) {
                $section = self::UPCOMING;
                $bonus = min(1.5, log10(1 + ($g['hypes'] ?? 0)) / 1.5);
            } else {
                continue;
            }
            $genres = GenreMap::map(array_merge(array_column($g['genres'] ?? [], 'name'), array_column($g['themes'] ?? [], 'name')));
            $genreScore = self::genreScore($genres, $profile['affinity']);
            $score = ($sim['weight'] ?? 0) + 2.5 * $genreScore + $bonus;
            $scored[$section][] = [
                'score' => $score,
                'reason' => $sim !== null
                    ? 'podobne do: '.implode(', ', array_slice($sim['sources'], 0, 3))
                    : self::genreReason($genres, $profile['affinity']),
                'data' => [
                    'igdbId' => $id,
                    'title' => $g['name'],
                    'releaseDate' => $date !== null ? gmdate('Y-m-d', $date) : null,
                    'upcoming' => $date !== null && $date > $now,
                    'genres' => $genres,
                    'cover' => isset($g['cover']['image_id']) ? sprintf(self::IMAGE, $g['cover']['image_id']) : null,
                    'rating' => $count >= 3 && $rating !== null ? (int) round($rating) : null,
                    'ratingCount' => $count,
                    'hypes' => $g['hypes'] ?? 0,
                    'developer' => self::developer($g),
                    'summary' => isset($g['summary']) ? trim((string) $g['summary']) : null,
                    'screenshots' => self::screenshots($g),
                    'trailer' => self::trailer($g),
                ],
            ];
        }

        $computedAt = date('c');
        $own = ! $this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        $this->pdo->exec('DELETE FROM recommendations');
        $insert = $this->pdo->prepare(
            'INSERT INTO recommendations (igdb_id, section, score, reason, data, computed_at) VALUES (?, ?, ?, ?, ?, ?)',
        );
        $counts = [];
        foreach ($scored as $section => $items) {
            usort($items, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
            $items = array_slice($items, 0, self::KEEP);
            foreach ($items as $item) {
                $insert->execute([
                    $item['data']['igdbId'],
                    $section,
                    round($item['score'], 3),
                    $item['reason'],
                    json_encode($item['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $computedAt,
                ]);
            }
            $counts[$section] = count($items);
        }
        if ($own) {
            $this->pdo->commit();
        }

        return $counts;
    }

    /** @return array<string, mixed>|null the cached recommendation of a game, as list() gives it */
    public function find(int $igdbId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT reason, data FROM recommendations WHERE igdb_id = ?');
        $stmt->execute([$igdbId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : json_decode((string) $row['data'], true) + ['reason' => $row['reason']];
    }

    public function dismiss(int $igdbId): void
    {
        $stmt = $this->pdo->prepare('SELECT data FROM recommendations WHERE igdb_id = ?');
        $stmt->execute([$igdbId]);
        $data = json_decode((string) $stmt->fetchColumn(), true);
        $this->pdo->prepare('REPLACE INTO recommendation_dismissed (igdb_id, title, dismissed_at) VALUES (?, ?, ?)')
            ->execute([$igdbId, $data['title'] ?? '', date('c')]);
    }

    /** Cofnięcie odrzucenia: gra wraca od razu, jeśli jest jeszcze w zapasie, inaczej przy najbliższym przeliczeniu */
    public function restore(int $igdbId): void
    {
        $this->pdo->prepare('DELETE FROM recommendation_dismissed WHERE igdb_id = ?')->execute([$igdbId]);
    }

    /** @return list<array{igdbId: int, title: string, dismissedAt: string}> */
    public function dismissed(): array
    {
        $rows = $this->pdo->query('SELECT igdb_id, title, dismissed_at FROM recommendation_dismissed ORDER BY dismissed_at DESC');

        return array_map(static fn (array $r): array => [
            'igdbId' => (int) $r['igdb_id'],
            'title' => $r['title'],
            'dismissedAt' => $r['dismissed_at'],
        ], $rows->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Waga gier, które mi się podobają (źródła „podobnych”), i sympatia do gatunków.
     *
     * @return array{liked: array<int, array{weight: float, title: string}>, affinity: array<string, float>}
     */
    private function profile(): array
    {
        $genres = Sql::groupConcat($this->pdo, 'n.name', '|');
        $rows = $this->pdo->query(
            "SELECT g.id, g.igdb_id, g.title, g.status, g.priority, g.badge, g.completion,
                (SELECT {$genres} FROM game_genres gg JOIN genres n ON n.id = gg.genre_id WHERE gg.game_id = g.id) AS genres
             FROM games g",
        )->fetchAll(PDO::FETCH_ASSOC);
        $liked = [];
        $likedGenres = [];
        $dislikedGenres = [];
        $likedTotal = 0.0;
        $dislikedTotal = 0;
        foreach ($rows as $r) {
            $weight = self::weight($r);
            $genres = array_filter(explode('|', (string) $r['genres']));
            if ($weight > 0) {
                if ($r['igdb_id'] !== null) {
                    $liked[(int) $r['igdb_id']] = ['weight' => $weight, 'title' => $r['title']];
                }
                foreach ($genres as $genre) {
                    $likedGenres[$genre] = ($likedGenres[$genre] ?? 0) + $weight;
                }
                $likedTotal += $weight;
            } elseif (in_array($r['status'], ['odpuszczone', 'nie_warto'], true)) {
                foreach ($genres as $genre) {
                    $dislikedGenres[$genre] = ($dislikedGenres[$genre] ?? 0) + 1;
                }
                $dislikedTotal++;
            }
        }
        $affinity = [];
        foreach (array_unique(array_merge(array_keys($likedGenres), array_keys($dislikedGenres))) as $genre) {
            $affinity[$genre] = ($likedGenres[$genre] ?? 0) / max(1, $likedTotal)
                - ($dislikedGenres[$genre] ?? 0) / max(1, $dislikedTotal);
        }

        return ['liked' => $liked, 'affinity' => $affinity];
    }

    /** @param array<string, mixed> $r */
    private static function weight(array $r): float
    {
        $base = match ($r['status']) {
            'ukonczone' => 1.0,
            'bez_konca' => 1.5,
            'do_ogrania' => match ($r['priority']) {
                'na_oku' => 1.0, 'normalny' => 0.5, default => 0.2
            },
            'do_kupienia', 'do_sprawdzenia' => match ($r['priority']) {
                'na_oku' => 0.7, 'normalny' => 0.3, default => 0.0
            },
            default => 0.0,
        };
        if ($r['status'] === 'ukonczone') {
            $base += match ($r['badge']) {
                'zlota' => 2.0, 'srebrna' => 1.0, default => 0.0
            };
            $base += match ($r['completion']) {
                'zloty' => 0.5, 'srebrny' => 0.25, default => 0.0
            };
        }

        return $base;
    }

    /**
     * Gry z biblioteki, DLC i odrzucone – razem z ich wersjami z bazy gier (gra bazowa edycji, remastery, remaki),
     * żeby nie polecać Skyrima komuś, kto ma Anniversary Edition.
     *
     * Do tego serie gier, które czekają w kolejce (Do ogrania / Do sprawdzenia / Do kupienia), z datą najwcześniejszej z nich.
     *
     * @return array{ids: array<int, true>, titles: array<string, true>, queuedSeries: array<int, int>}
     */
    private function known(): array
    {
        $ids = [];
        $titles = [];
        $sql = 'SELECT igdb_id, title FROM games UNION ALL SELECT igdb_id, title FROM dlcs'
            .' UNION ALL SELECT igdb_id, title FROM recommendation_dismissed';
        foreach ($this->pdo->query($sql) as $r) {
            if ($r['igdb_id'] !== null) {
                $ids[(int) $r['igdb_id']] = true;
            }
            $titles[self::norm((string) $r['title'])] = true;
        }
        $own = $this->pdo->query('SELECT igdb_id, status FROM games WHERE igdb_id IS NOT NULL')->fetchAll(PDO::FETCH_KEY_PAIR);
        $queuedSeries = [];
        foreach (array_chunk(array_map('intval', array_keys($own)), self::CHUNK) as $chunk) {
            $rows = $this->igdb->query('games', sprintf(
                'fields version_parent,remasters,remakes,collections,first_release_date; where id = (%s); limit 500;',
                implode(',', $chunk),
            ));
            foreach ($rows as $row) {
                if (Status::from((string) $own[$row['id']])->isQueued() && isset($row['first_release_date'])) {
                    foreach ($row['collections'] ?? [] as $series) {
                        $queuedSeries[$series] = min($queuedSeries[$series] ?? PHP_INT_MAX, (int) $row['first_release_date']);
                    }
                }
                foreach (array_merge([$row['version_parent'] ?? null], $row['remasters'] ?? [], $row['remakes'] ?? []) as $id) {
                    if ($id !== null) {
                        $ids[(int) $id] = true;
                    }
                }
            }
        }

        return ['ids' => $ids, 'titles' => $titles, 'queuedSeries' => $queuedSeries];
    }

    /**
     * Późniejsza część serii, z której jakaś gra czeka jeszcze w kolejce – nie polecam, dopóki jej nie skończę
     * (albo nie odpuszczę). Kontynuacje gier odpuszczonych i „Nie warto” zostają.
     *
     * @param  array<string, mixed>  $g
     * @param  array<int, int>  $queuedSeries
     */
    private static function isWaitingSequel(array $g, array $queuedSeries): bool
    {
        foreach ($g['collections'] ?? [] as $series) {
            if (isset($queuedSeries[$series]) && ($g['first_release_date'] ?? PHP_INT_MAX) > $queuedSeries[$series]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bez gier tylko sieciowych (musi mieć tryb dla jednego gracza, jeśli IGDB zna tryby; nigdy MMO i battle royale)
     * oraz bez sportu, wyścigów i gier imprezowych.
     *
     * @param  array<string, mixed>  $g
     */
    private static function isWanted(array $g): bool
    {
        $modes = $g['game_modes'] ?? [];
        if ($modes !== [] && (! in_array(self::SINGLE_PLAYER, $modes, true) || array_intersect($modes, self::ONLINE_ONLY) !== [])) {
            return false;
        }
        $names = array_merge(array_column($g['genres'] ?? [], 'name'), array_column($g['themes'] ?? [], 'name'));

        return array_intersect($names, self::SKIPPED_GENRES) === [];
    }

    /**
     * @param  array<string, mixed>  $g
     * @param  array{ids: array<int, true>, titles: array<string, true>, queuedSeries: array<int, int>}  $known
     */
    private function isKnown(array $g, array $known): bool
    {
        if (isset($known['ids'][$g['id']]) || isset($g['version_parent']) || isset($known['titles'][self::norm($g['name'])])) {
            return true;
        }
        foreach (array_merge($g['remasters'] ?? [], $g['remakes'] ?? []) as $id) {
            if (isset($known['ids'][$id])) {
                return true;
            }
        }

        return false;
    }

    /**
     * „Podobne gry” z IGDB dla lubianych gier: suma wag źródeł i ich tytuły (najmocniejsze pierwsze).
     *
     * @param  array<int, array{weight: float, title: string}>  $liked
     * @return array<int, array{weight: float, sources: list<string>}>
     */
    private function similar(array $liked): array
    {
        $out = [];
        foreach (array_chunk(array_keys($liked), self::CHUNK) as $chunk) {
            $rows = $this->igdb->query('games', sprintf(
                'fields similar_games; where id = (%s); limit 500;',
                implode(',', $chunk),
            ));
            foreach ($rows as $row) {
                $source = $liked[$row['id']] ?? null;
                if ($source === null) {
                    continue;
                }
                foreach ($row['similar_games'] ?? [] as $id) {
                    $out[$id]['weight'] = ($out[$id]['weight'] ?? 0) + $source['weight'];
                    $out[$id]['sources'][$source['title']] = $source['weight'];
                }
            }
        }
        foreach ($out as &$item) {
            arsort($item['sources']);
            $item['sources'] = array_keys($item['sources']);
        }

        return $out;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function fetch(array $ids, string $extra): array
    {
        $out = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $rows = $this->igdb->query('games', sprintf(
                '%s where id = (%s) & platforms = (%d) & game_type = (%s)%s; limit 500;',
                self::FIELDS,
                implode(',', $chunk),
                self::PC,
                self::GAME_TYPES,
                $extra,
            ));
            foreach ($rows as $row) {
                $out[$row['id']] = $row;
            }
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function pool(string $where): array
    {
        $rows = $this->igdb->query('games', sprintf(
            '%s where platforms = (%d) & game_type = (%s) & version_parent = null & %s; limit 500;',
            self::FIELDS,
            self::PC,
            self::GAME_TYPES,
            $where,
        ));
        $out = [];
        foreach ($rows as $row) {
            $out[$row['id']] = $row;
        }

        return $out;
    }

    /**
     * @param  list<string>  $genres
     * @param  array<string, float>  $affinity
     */
    private static function genreScore(array $genres, array $affinity): float
    {
        $values = array_map(static fn (string $g): float => $affinity[$g] ?? 0.0, $genres);
        rsort($values);
        $negative = array_filter($values, static fn (float $v): bool => $v < 0);

        return array_sum(array_slice(array_filter($values, static fn (float $v): bool => $v > 0), 0, 3)) + array_sum($negative);
    }

    /**
     * @param  list<string>  $genres
     * @param  array<string, float>  $affinity
     */
    private static function genreReason(array $genres, array $affinity): string
    {
        $liked = array_values(array_filter($genres, static fn (string $g): bool => ($affinity[$g] ?? 0) > 0.05));
        usort($liked, static fn (string $a, string $b): int => $affinity[$b] <=> $affinity[$a]);
        $specific = array_values(array_diff($liked, self::COMMON_GENRES));
        $liked = $specific !== [] ? $specific : $liked;

        return $liked !== [] ? 'lubisz: '.implode(', ', array_slice($liked, 0, 3)) : '';
    }

    /**
     * Zrzuty ekranu (a gdy ich brak – grafiki) w dwóch rozmiarach: miniatura i pełny ekran
     *
     * @param  array<string, mixed>  $g
     * @return list<array{thumb: string, full: string}>
     */
    private static function screenshots(array $g): array
    {
        $ids = array_column($g['screenshots'] ?? [], 'image_id') ?: array_column($g['artworks'] ?? [], 'image_id');

        return array_map(static fn (string $id): array => [
            'thumb' => sprintf(self::SHOT, 't_screenshot_med', $id),
            'full' => sprintf(self::SHOT, 't_1080p', $id),
        ], array_slice($ids, 0, self::SHOTS));
    }

    /** @param array<string, mixed> $g identyfikator zwiastuna na YouTube (pierwszy z „trailer” w nazwie, inaczej pierwszy film) */
    private static function trailer(array $g): ?string
    {
        $videos = $g['videos'] ?? [];
        foreach ($videos as $v) {
            if (stripos((string) ($v['name'] ?? ''), 'trailer') !== false) {
                return $v['video_id'];
            }
        }

        return $videos[0]['video_id'] ?? null;
    }

    /** @param array<string, mixed> $g */
    private static function developer(array $g): ?string
    {
        foreach ($g['involved_companies'] ?? [] as $c) {
            if (($c['developer'] ?? false) && isset($c['company']['name'])) {
                return $c['company']['name'];
            }
        }

        return null;
    }

    /** Tytuł do porównań: bez dopisków wydania (Enhanced Edition, Remastered, Director's Cut…) i znaków */
    private static function norm(string $title): string
    {
        $base = (string) preg_replace(self::EDITION, '', mb_strtolower($title));

        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $base);
    }
}
