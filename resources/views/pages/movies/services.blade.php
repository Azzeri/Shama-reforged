<?php

use App\Models\MovieService;
use App\Movies\MovieSourceUnavailable;
use App\Movies\Poster;
use App\Movies\Subscriptions;
use App\Movies\Tmdb\TmdbClient;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Our subscriptions: the streaming services of the country with the subscribed ones ticked.
 */
new #[Layout('layouts::app')] class extends Component {
    public string $search = '';

    public ?string $error = null;

    public function render()
    {
        return $this->view()->title(__('Our subscriptions'));
    }

    #[Computed]
    public function configured(): bool
    {
        return app(TmdbClient::class)->configured();
    }

    /**
     * @return Collection<int, MovieService>
     */
    #[Computed]
    public function services(): Collection
    {
        return app(Subscriptions::class)->all();
    }

    /** Called once the page is on screen: an empty list means the first visit, so read it now. */
    public function firstLoad(): void
    {
        if ($this->configured && $this->services->isEmpty()) {
            $this->refresh();
        }
    }

    public function refresh(): void
    {
        $this->error = null;
        try {
            app(Subscriptions::class)->sync();
        } catch (MovieSourceUnavailable $e) {
            $this->error = $e->getMessage();
        }
        unset($this->services);
    }

    public function toggle(int $providerId): void
    {
        $service = MovieService::query()->where('provider_id', $providerId)->first();
        if ($service !== null) {
            app(Subscriptions::class)->set($providerId, ! $service->subscribed);
        }
        unset($this->services);
    }
}; ?>

@php
$needle = mb_strtolower(trim($search));
$listed = $this->services->filter(fn ($service) => $needle === '' || str_contains(mb_strtolower($service->name), $needle));
$ticked = $this->services->where('subscribed', true);
@endphp
<section class="w-full space-y-4 lg:max-w-[720px]" wire:init="firstLoad">
    <x-ui.sub-header :title="__('Our subscriptions')" :back-href="route('movies.index')" :back-label="__('Films and series')">
        <x-slot:action>
            @if ($this->configured)
            <x-ui.pill variant="outline" :icon="false" wire:click="refresh" wire:loading.attr="disabled" wire:target="refresh, firstLoad" class="disabled:opacity-45">
                <span wire:loading.remove wire:target="refresh, firstLoad">{{ __('Refresh the list') }}</span>
                <span wire:loading wire:target="refresh, firstLoad">{{ __('Refreshing…') }}</span>
            </x-ui.pill>
            @endif
        </x-slot:action>
        <p class="text-[13px] text-muted">{{ __('Tick the services you pay for. Titles available there are marked, come first in the recommendations, and you get an e-mail when a waiting title appears on one of them.') }}</p>
    </x-ui.sub-header>

    @unless ($this->configured)
    <x-movies.missing-key />
    @endunless

    @if ($error)
    <p role="alert" class="rounded-[14px] bg-today px-3.5 py-2.5 text-[14px] font-medium text-today-ink">{{ $error }}</p>
    @endif

    @if ($this->services->isNotEmpty())
    <p class="text-[14px] text-ink-soft">
        @if ($ticked->isEmpty())
        {{ __('No service ticked yet.') }}
        @else
        <span class="font-semibold text-ink">{{ __('Ticked:') }}</span> {{ $ticked->pluck('name')->implode(', ') }}
        @endif
    </p>
    <x-ui.search-input id="services-search" wire:model.live.debounce.200ms="search" autocomplete="off" :placeholder="__('Search for a service…')" />
    <x-ui.card>
        @forelse ($listed as $service)
        <label wire:key="service-{{ $service->provider_id }}" class="flex min-h-[56px] cursor-pointer items-center gap-3 px-3.5 py-2 @if (! $loop->first) border-t border-divider @endif">
            <span class="relative block size-9 shrink-0 overflow-hidden rounded-[9px] bg-sand">
                @if (Poster::url($service->logo_path, Poster::THUMB))
                <img src="{{ Poster::url($service->logo_path, Poster::THUMB) }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="absolute inset-0 size-full object-cover">
                @endif
            </span>
            <span class="min-w-0 flex-1 text-[15px] font-medium text-ink">{{ $service->name }}</span>
            <input type="checkbox" role="switch" class="peer sr-only" wire:click="toggle({{ $service->provider_id }})" @checked($service->subscribed) />
            <span class="relative h-7 w-12 shrink-0 rounded-full bg-field transition-colors peer-checked:bg-sage peer-focus-visible:ring-2 peer-focus-visible:ring-ink after:absolute after:left-0.5 after:top-0.5 after:size-6 after:rounded-full after:bg-surface after:shadow after:transition-transform peer-checked:after:translate-x-5"></span>
        </label>
        @empty
        <p class="px-3.5 py-4 text-[14px] text-muted">{{ __('No service matches the search.') }}</p>
        @endforelse
    </x-ui.card>
    @elseif ($this->configured)
    <x-ui.card class="px-4 py-8 text-center">
        <p class="font-fraunces text-[20px] font-semibold text-ink">{{ __('Reading the list of services…') }}</p>
    </x-ui.card>
    @endif

    <x-movies.attribution />
</section>
