<?php

namespace App\Movies;

use App\Models\MovieDismissal;
use App\Models\MovieRecommendation;
use App\Models\MovieService;
use App\Models\MovieTitle;
use App\Models\Setting;
use App\Movies\Tmdb\TmdbClient;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Suggestions of films and series: titles similar to the ones the viewers liked or plan to
 * watch, what is new, what is coming and the classics. The lists are computed from TMDB and
 * kept in a table; titles already in the library and dismissed ones never show, and titles
 * on a subscribed service come first.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Recommendations
{
    private const COMPUTED_AT = 'movies.recommendations_at';

    private const SEED_WEIGHT = 10;

    private const REASON_TITLES = 2;

    private const SUMMARY = 'summary';

    /**
     * Constructor
     */
    public function __construct(
        private TmdbClient $tmdb,
    ) {}

    public function computedAt(): ?CarbonInterface
    {
        $at = Setting::get(self::COMPUTED_AT);

        return is_string($at) ? Date::parse($at) : null;
    }

    /**
     * The cached suggestions by section without library and dismissed titles: first the ones
     * on a subscribed service, then the rest, each group best first.
     *
     * @return array<string, Collection<int, MovieRecommendation>>
     */
    public function sections(): array
    {
        $hidden = $this->hidden();
        $subscribed = MovieService::subscribedIds();
        $all = MovieRecommendation::query()->orderByDesc('score')->orderBy('id')->get()
            ->reject(static fn (MovieRecommendation $rec): bool => isset($hidden[$rec->reference()]))
            ->sortByDesc(static fn (MovieRecommendation $rec): bool => $rec->subscriptionServices($subscribed) !== [])
            ->groupBy(static fn (MovieRecommendation $rec): string => $rec->section->value);

        $sections = [];
        foreach (RecommendationSection::cases() as $section) {
            $sections[$section->value] = $all->get($section->value, new Collection)->values();
        }

        return $sections;
    }

    /**
     * The cached suggestion of a title given by its reference, e.g. "movie-603".
     */
    public function suggestion(string $reference): ?MovieRecommendation
    {
        $type = MediaType::tryFrom(Str::before($reference, '-'));
        $tmdbId = Str::after($reference, '-');

        return $type === null || ! ctype_digit($tmdbId) ? null : MovieRecommendation::query()
            ->where('media_type', $type)
            ->where('tmdb_id', (int) $tmdbId)
            ->first();
    }

    /**
     * Computes every section anew. Nothing changes when the film database cannot be asked.
     *
     * @throws MovieSourceUnavailable
     */
    public function rebuild(): void
    {
        $hidden = $this->hidden();
        $now = Date::now();
        $rows = [
            ...$this->withServices($this->forYou($hidden)),
            ...$this->withServices($this->newReleases($hidden, $now)),
            ...$this->upcoming($hidden, $now),
            ...$this->withServices($this->classics($hidden, $now)),
        ];

        DB::transaction(static function () use ($rows, $now): void {
            MovieRecommendation::query()->delete();
            foreach ($rows as $row) {
                unset($row[self::SUMMARY]);
                MovieRecommendation::query()->create($row + ['computed_at' => $now]);
            }
        });
        Setting::put(self::COMPUTED_AT, $now->toIso8601String());
    }

    public function dismiss(MediaType $type, int $tmdbId, string $title): void
    {
        MovieDismissal::query()->updateOrCreate(
            ['tmdb_id' => $tmdbId, 'media_type' => $type],
            ['title' => $title],
        );
    }

    public function restore(MediaType $type, int $tmdbId): void
    {
        MovieDismissal::query()->where('tmdb_id', $tmdbId)->where('media_type', $type)->delete();
    }

    /**
     * @return Collection<int, MovieDismissal>
     */
    public function dismissed(): Collection
    {
        return MovieDismissal::query()->latest()->latest('id')->get();
    }

    /**
     * References ("movie-603") of the titles that must not be suggested.
     *
     * @return array<string, true>
     */
    private function hidden(): array
    {
        $hidden = [];
        foreach ([MovieTitle::query(), MovieDismissal::query()] as $query) {
            foreach ($query->toBase()->get(['tmdb_id', 'media_type']) as $row) {
                $hidden[$row->media_type.'-'.$row->tmdb_id] = true;
            }
        }

        return $hidden;
    }

    /**
     * Titles TMDB recommends for the seeds (titles a viewer rated highly or wants to watch):
     * the more seeds point to a title, the higher it stands; the TMDB rating settles the rest.
     *
     * @param  array<string, true>  $hidden
     * @return list<array<string, mixed>>
     */
    private function forYou(array $hidden): array
    {
        $liked = (int) config('movies.recommendations.seed_rating');
        $seeds = MovieTitle::query()
            ->where(static fn ($query) => $query
                ->where(Viewer::Me->stateColumn(), ViewerState::Wants)
                ->orWhere(Viewer::Partner->stateColumn(), ViewerState::Wants)
                ->orWhere(Viewer::Me->ratingColumn(), '>=', $liked)
                ->orWhere(Viewer::Partner->ratingColumn(), '>=', $liked))
            ->latest('updated_at')
            ->limit((int) config('movies.recommendations.max_seeds'))
            ->get();

        $found = [];
        foreach ($seeds as $seed) {
            $kind = max((int) $seed->rating_me, (int) $seed->rating_partner) >= $liked
                ? MovieRecommendation::SEEDS_WATCHED
                : MovieRecommendation::SEEDS_WANTED;
            foreach ($this->tmdb->recommendations($seed->media_type, $seed->tmdb_id) as $title) {
                $key = $title->reference();
                if (isset($hidden[$key]) || ! $this->wellRated($title)) {
                    continue;
                }
                $found[$key] ??= ['title' => $title, 'count' => 0, 'seeds' => []];
                $found[$key]['count']++;
                $found[$key]['seeds'][$kind][] = $seed->title;
            }
        }

        $rows = [];
        foreach ($found as $item) {
            $reasons = array_map(
                static fn (array $titles): array => array_slice($titles, 0, self::REASON_TITLES),
                $item['seeds'],
            );
            $score = $item['count'] * self::SEED_WEIGHT + (float) $item['title']->rating;
            $rows[] = $this->row($item['title'], RecommendationSection::ForYou, $score, $reasons);
        }

        return $this->best($rows);
    }

    /**
     * Films in cinemas and series that started not long ago and are on the air, well rated,
     * the most popular first. Long-running series are left out: the list of series on the
     * air is mostly soaps and daily shows.
     *
     * @param  array<string, true>  $hidden
     * @return list<array<string, mixed>>
     */
    private function newReleases(array $hidden, CarbonInterface $now): array
    {
        $startedSince = $now->subMonths((int) config('movies.recommendations.new_series_months'))->toDateString();
        $series = array_filter(
            $this->tmdb->onTheAir(),
            static fn (TitleSummary $title): bool => $title->releaseDate !== null
                && $title->releaseDate >= $startedSince,
        );

        $rows = [];
        foreach ([...$this->tmdb->nowPlaying(), ...$series] as $title) {
            if (! isset($hidden[$title->reference()]) && $this->wellRated($title)) {
                $rows[$title->reference()] = $this->row(
                    $title,
                    RecommendationSection::NewReleases,
                    $title->popularity,
                );
            }
        }

        return $this->best(array_values($rows));
    }

    /**
     * Films with the release still ahead, the nearest first.
     *
     * @param  array<string, true>  $hidden
     * @return list<array<string, mixed>>
     */
    private function upcoming(array $hidden, CarbonInterface $now): array
    {
        $today = $now->toDateString();
        $rows = [];
        foreach ($this->tmdb->upcoming() as $title) {
            if (isset($hidden[$title->reference()]) || $title->releaseDate === null) {
                continue;
            }
            if ($title->releaseDate > $today) {
                $days = (float) $now->startOfDay()->diffInDays(Date::parse($title->releaseDate));
                $rows[$title->reference()] = $this->row($title, RecommendationSection::Upcoming, -$days);
            }
        }

        return $this->best(array_values($rows));
    }

    /**
     * Old films and series with a high rating from many voters, the best rated first.
     *
     * @param  array<string, true>  $hidden
     * @return list<array<string, mixed>>
     */
    private function classics(array $hidden, CarbonInterface $now): array
    {
        $rules = (array) config('movies.recommendations.classics');
        $releasedBy = $now->subYears((int) $rules['min_age_years'])->toDateString();
        $minRating = (float) $rules['min_rating'];
        $titles = [
            ...$this->tmdb->classics(
                MediaType::Movie,
                $releasedBy,
                $minRating,
                (int) $rules['min_votes_movie'],
                (int) $rules['pages_movie'],
            ),
            ...$this->tmdb->classics(
                MediaType::Series,
                $releasedBy,
                $minRating,
                (int) $rules['min_votes_series'],
                (int) $rules['pages_series'],
            ),
        ];

        $rows = [];
        foreach ($titles as $title) {
            if (! isset($hidden[$title->reference()])) {
                $rows[$title->reference()] = $this->row(
                    $title,
                    RecommendationSection::Classics,
                    (float) $title->rating,
                );
            }
        }

        return $this->best(array_values($rows));
    }

    /**
     * Adds the subscription services to the best titles of a section. Nothing is asked when
     * no service is ticked: there would be nothing to mark.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withServices(array $rows): array
    {
        if (MovieService::subscribedIds() === []) {
            return $rows;
        }

        $checked = array_slice($rows, 0, (int) config('movies.recommendations.providers_per_section'));
        $services = $this->tmdb->subscriptionServices(array_column($checked, self::SUMMARY));
        foreach ($checked as $index => $row) {
            $rows[$index]['providers'] = $services[$row[self::SUMMARY]->reference()] ?? null;
        }

        return $rows;
    }

    private function wellRated(TitleSummary $title): bool
    {
        return $title->rating !== null
            && $title->rating >= (float) config('movies.recommendations.min_rating')
            && $title->votes >= (int) config('movies.recommendations.min_votes');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function best(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($rows, 0, (int) config('movies.recommendations.per_section'));
    }

    /**
     * @param  array<string, list<string>>  $seeds
     * @return array<string, mixed>
     */
    private function row(TitleSummary $title, RecommendationSection $section, float $score, array $seeds = []): array
    {
        return [
            self::SUMMARY => $title,
            'tmdb_id' => $title->tmdbId,
            'media_type' => $title->type,
            'section' => $section,
            'score' => $score,
            'title' => $title->title,
            'release_date' => $title->releaseDate,
            'poster_path' => $title->posterPath,
            'overview' => $title->overview,
            'rating' => $title->rating,
            'seeds' => $seeds === [] ? null : $seeds,
            'providers' => null,
        ];
    }
}
