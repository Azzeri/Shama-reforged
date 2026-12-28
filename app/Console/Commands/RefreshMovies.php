<?php

namespace App\Console\Commands;

use App\Models\MovieTitle;
use App\Movies\Library;
use App\Movies\MovieSourceUnavailable;
use App\Movies\Recommendations;
use App\Movies\SubscriptionWatch;
use App\Movies\Tmdb\TmdbClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Daily upkeep of the films and series library: where to watch and the outside ratings of
 * a limited number of titles (the ones added without their details first, then the ones
 * still to be watched or checked, the title read longest ago first), an e-mail about
 * waiting titles that newly appeared on a subscribed service, then the recommendations
 * anew. Without the TMDB key the command ends quietly.
 *
 * @author Mariusz Waloszczyk
 */
#[Signature('movies:refresh')]
#[Description('Refresh where-to-watch data, ratings and recommendations of films and series')]
final class RefreshMovies extends Command
{
    public function handle(
        TmdbClient $tmdb,
        Library $library,
        SubscriptionWatch $watch,
        Recommendations $recommendations,
    ): int {
        if (! $tmdb->configured()) {
            return self::SUCCESS;
        }

        try {
            $titles = MovieTitle::query()
                ->orderByRaw('refreshed_at is not null')
                ->oldest('refreshed_at')
                ->get()
                ->sortByDesc(static fn (MovieTitle $title): array => [$title->isIncomplete(), $title->isPending()])
                ->take((int) config('movies.refresh_per_run'));
            foreach ($titles as $title) {
                $library->refresh($title);
            }
            $this->info("Refreshed {$titles->count()} titles.");
        } catch (MovieSourceUnavailable $e) {
            $this->warn($e->getMessage());
        }

        $news = $watch->record(announce: true);
        if ($watch->notify($news)) {
            $this->info("Sent the e-mail about {$news->count()} new appearances on subscribed services.");
        }

        try {
            $recommendations->rebuild();
            $this->info('Recommendations rebuilt.');
        } catch (MovieSourceUnavailable $e) {
            $this->warn($e->getMessage());
        }

        return self::SUCCESS;
    }
}
