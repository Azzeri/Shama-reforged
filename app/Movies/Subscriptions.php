<?php

namespace App\Movies;

use App\Models\MovieService;
use App\Movies\Tmdb\TmdbClient;
use Illuminate\Database\Eloquent\Collection;

/**
 * The streaming services of the country and which of them the household subscribes to.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Subscriptions
{
    /**
     * Constructor
     */
    public function __construct(
        private TmdbClient $tmdb,
        private SubscriptionWatch $watch,
    ) {}

    /**
     * Subscribed services first, then the rest in TMDB's order.
     *
     * @return Collection<int, MovieService>
     */
    public function all(): Collection
    {
        return MovieService::query()->orderByDesc('subscribed')->orderBy('priority')->orderBy('name')->get();
    }

    /**
     * Reads the list of services again; the ticks stay.
     *
     * @throws MovieSourceUnavailable
     */
    public function sync(): void
    {
        foreach ($this->tmdb->services() as $service) {
            MovieService::query()->updateOrCreate(
                ['provider_id' => $service['id']],
                ['name' => $service['name'], 'logo_path' => $service['logo'], 'priority' => $service['priority']],
            );
        }
    }

    /**
     * Ticks or unticks a service. Titles already on a newly ticked service are not news.
     */
    public function set(int $providerId, bool $subscribed): void
    {
        MovieService::query()->where('provider_id', $providerId)->update(['subscribed' => $subscribed]);
        $this->watch->record(announce: false);
    }
}
