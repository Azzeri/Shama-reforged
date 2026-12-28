<?php

namespace App\Movies;

use App\Mail\NewOnSubscriptions;
use App\Models\MovieAvailability;
use App\Models\MovieService;
use App\Models\MovieTitle;
use Illuminate\Container\Attributes\Config;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;

/**
 * Keeps track of which library titles are on the subscribed services, to tell when a title
 * somebody still wants to watch (or one to check) newly appears on one of them.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class SubscriptionWatch
{
    /**
     * Constructor
     */
    public function __construct(
        #[Config('movies.mail_to')] private ?string $mailTo,
    ) {}

    /**
     * Brings the record in line with the stored "where to watch" data: titles that left a
     * service are forgotten (coming back counts as new), new appearances are written down.
     * With $announce the new appearances of pending titles are marked as news and returned.
     *
     * @return Collection<int, MovieAvailability>
     */
    public function record(bool $announce): Collection
    {
        $subscribed = MovieService::subscribedIds();
        $known = MovieAvailability::query()->get()
            ->keyBy(static fn (MovieAvailability $row): string => $row->movie_title_id.'-'.$row->provider_id);
        $news = new Collection;

        foreach (MovieTitle::query()->get() as $title) {
            foreach ($title->subscriptionServices($subscribed) as $service) {
                $key = $title->id.'-'.$service['id'];
                if ($known->has($key)) {
                    $known->forget($key);

                    continue;
                }
                $isNews = $announce && $title->isPending();
                $row = MovieAvailability::query()->create([
                    'movie_title_id' => $title->id,
                    'provider_id' => $service['id'],
                    'provider_name' => $service['name'],
                    'announced_at' => $isNews ? Date::now() : null,
                ]);
                if ($isNews) {
                    $news->push($row->setRelation('title', $title));
                }
            }
        }
        MovieAvailability::query()->whereKey($known->modelKeys())->delete();

        return $news;
    }

    /**
     * Writes down the subscribed services a title is on without calling them news: for a title
     * that has just come to the library or has just got its details.
     */
    public function acknowledge(MovieTitle $title): void
    {
        foreach ($title->subscriptionServices(MovieService::subscribedIds()) as $service) {
            MovieAvailability::query()->firstOrCreate(
                ['movie_title_id' => $title->id, 'provider_id' => $service['id']],
                ['provider_name' => $service['name']],
            );
        }
    }

    /**
     * News not dismissed yet, about titles still ahead of somebody.
     *
     * @return Collection<int, MovieAvailability>
     */
    public function news(): Collection
    {
        return MovieAvailability::query()
            ->whereNotNull('announced_at')
            ->whereNull('dismissed_at')
            ->with('title')
            ->latest('announced_at')
            ->get()
            ->filter(static fn (MovieAvailability $row): bool => $row->title->isPending())
            ->values();
    }

    public function dismissNews(): void
    {
        MovieAvailability::query()
            ->whereNotNull('announced_at')
            ->whereNull('dismissed_at')
            ->update(['dismissed_at' => Date::now()]);
    }

    /**
     * E-mails the news; without news or without a recipient nothing is sent.
     *
     * @param  Collection<int, MovieAvailability>  $news
     */
    public function notify(Collection $news): bool
    {
        $recipients = array_values(array_filter(array_map(trim(...), explode(',', (string) $this->mailTo))));
        if ($news->isEmpty() || $recipients === []) {
            return false;
        }
        Mail::to($recipients)->send(new NewOnSubscriptions($news));

        return true;
    }
}
