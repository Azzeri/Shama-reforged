<?php

use App\Models\MovieAvailability;
use App\Models\MovieService;
use App\Models\MovieTitle;
use App\Movies\LibrarySort;
use App\Movies\MediaType;
use App\Movies\Shelf;
use App\Movies\SubscriptionWatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Library of films and series: shelves derived from the two viewers' states, filters, search and sorting.
 */
new #[Layout('layouts::app')] class extends Component {
    #[Url(as: 'polka')]
    public string $shelf = '';

    #[Url(as: 'typ')]
    public string $type = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'sort')]
    public string $sort = LibrarySort::Added->value;

    #[Url(as: 'abonament')]
    public bool $subscribedOnly = false;

    public function render()
    {
        return $this->view()->title(__('Films and series'));
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function subscribedIds(): array
    {
        return MovieService::subscribedIds();
    }

    /**
     * Titles that pass the type, subscription and search filters, in the chosen order (all shelves).
     *
     * @return Collection<int, MovieTitle>
     */
    #[Computed]
    public function matching(): Collection
    {
        $type = MediaType::tryFrom($this->type);
        $needle = Str::lower(Str::ascii(trim($this->search)));
        $titles = MovieTitle::query()->get()
            ->when($type !== null, fn (Collection $all) => $all->where('media_type', $type))
            ->when($this->subscribedOnly, fn (Collection $all) => $all->filter(
                fn (MovieTitle $title): bool => $title->subscriptionServices($this->subscribedIds) !== [],
            ))
            ->when($needle !== '', fn (Collection $all) => $all->filter(
                static fn (MovieTitle $title): bool => Str::contains(
                    Str::lower(Str::ascii($title->title.' '.$title->original_title)),
                    $needle,
                ),
            ));

        return (LibrarySort::tryFrom($this->sort) ?? LibrarySort::Added)->apply($titles)->values();
    }

    /**
     * @return Collection<int, MovieTitle>
     */
    #[Computed]
    public function shown(): Collection
    {
        $shelf = Shelf::tryFrom($this->shelf);

        return $shelf === null
            ? $this->matching
            : $this->matching->filter(
                static fn (MovieTitle $title): bool => in_array($shelf, $title->shelves(), true),
            )->values();
    }

    /**
     * @return array<string, int> number of matching titles on each shelf
     */
    #[Computed]
    public function counts(): array
    {
        $counts = array_fill_keys(array_column(Shelf::cases(), 'value'), 0);
        foreach ($this->matching as $title) {
            foreach ($title->shelves() as $shelf) {
                $counts[$shelf->value]++;
            }
        }

        return $counts;
    }

    /**
     * @return Collection<int, MovieAvailability> waiting titles that newly appeared on a subscribed service
     */
    #[Computed]
    public function news(): Collection
    {
        return app(SubscriptionWatch::class)->news();
    }

    /** A change made in the details panel: the list, the counts and the news are read again. */
    #[On('movies-changed')]
    public function reload(): void
    {
        unset($this->matching, $this->shown, $this->counts, $this->news);
    }

    public function dismissNews(): void
    {
        app(SubscriptionWatch::class)->dismissNews();
        unset($this->news);
    }
}; ?>

@php
$chip = 'inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border px-3.5 text-[14px] font-medium whitespace-nowrap transition-colors';
$on = 'bg-ink border-ink text-surface';
$off = 'border-field bg-surface text-ink';
$total = MovieTitle::query()->count();
@endphp
<section class="flex w-full flex-col gap-3 lg:gap-5">
    <header class="flex flex-wrap items-center gap-x-3 gap-y-3">
        <h1 data-large-title class="font-fraunces text-[28px] lg:text-[32px] font-semibold leading-none tracking-[-0.01em] text-ink lg:mr-2">{{ __('Films and series') }}</h1>
        <div class="order-3 w-full lg:order-none lg:w-auto lg:flex-1 lg:max-w-[360px]">
            <x-ui.search-input id="movies-search" wire:model.live.debounce.250ms="search" autocomplete="off" :placeholder="__('Search for a title…')" />
        </div>
        <span class="flex-1"></span>
        <a href="{{ route('movies.services') }}" wire:navigate class="order-2 inline-flex h-11 shrink-0 items-center rounded-[14px] border border-field bg-surface px-3.5 text-[14px] font-medium text-ink lg:order-none">{{ __('Subscriptions') }}</a>
        <a href="{{ route('movies.create') }}" wire:navigate aria-label="{{ __('Add title') }}" class="order-2 inline-flex size-11 shrink-0 items-center justify-center gap-2 rounded-full bg-terracotta text-[15px] font-semibold text-white transition-colors hover:bg-terracotta-dark lg:order-none lg:w-auto lg:rounded-[14px] lg:px-5">
            <x-icon.plus class="size-5" />
            <span class="hidden lg:inline">{{ __('Add title') }}</span>
        </a>
    </header>

    <x-movies.nav current="movies.index" />

    @if ($this->news->isNotEmpty())
    <div role="status" class="flex items-start gap-3 rounded-[14px] bg-sage-light px-3.5 py-3 text-[14px] text-forest">
        <div class="min-w-0 flex-1">
            <p class="font-semibold">{{ __('New in your subscriptions') }}</p>
            <ul class="mt-1 space-y-0.5">
                @foreach ($this->news->groupBy('movie_title_id') as $rows)
                <li wire:key="news-{{ $rows->first()->movie_title_id }}">
                    <a href="{{ route('movies.show', $rows->first()->title) }}" wire:navigate class="font-semibold underline">{{ $rows->first()->title->title }}</a>
                    – {{ $rows->pluck('provider_name')->implode(', ') }}
                </li>
                @endforeach
            </ul>
        </div>
        <button type="button" wire:click="dismissNews" class="shrink-0 text-[14px] font-semibold text-terracotta">{{ __('Got it') }}</button>
    </div>
    @endif

    <div class="flex flex-col gap-3">
        <div role="tablist" aria-label="{{ __('Status') }}" class="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:flex-wrap lg:overflow-visible lg:px-0">
            <button type="button" role="tab" wire:click="$set('shelf', '')" aria-selected="{{ $shelf === '' ? 'true' : 'false' }}" class="{{ $chip }} {{ $shelf === '' ? $on : $off }}">
                {{ __('All') }}<span class="font-normal opacity-75">{{ $this->matching->count() }}</span>
            </button>
            @foreach (Shelf::cases() as $option)
            <button type="button" role="tab" wire:click="$set('shelf', '{{ $option->value }}')" aria-selected="{{ $shelf === $option->value ? 'true' : 'false' }}" class="{{ $chip }} {{ $shelf === $option->value ? $on : $off }}">
                {{ $option->label() }}<span class="font-normal opacity-75">{{ $this->counts[$option->value] }}</span>
            </button>
            @endforeach
        </div>
        <div class="-mx-4 flex items-center gap-2 overflow-x-auto px-4 lg:mx-0 lg:flex-wrap lg:overflow-visible lg:px-0">
            <span class="mr-1 shrink-0 text-[13px] text-muted">{{ __('Show only:') }}</span>
            @foreach (MediaType::cases() as $option)
            <button type="button" wire:click="$set('type', '{{ $type === $option->value ? '' : $option->value }}')" aria-pressed="{{ $type === $option->value ? 'true' : 'false' }}" class="{{ $chip }} {{ $type === $option->value ? 'bg-sage border-sage text-white' : $off }}">{{ $option === MediaType::Movie ? __('Films') : __('TV shows') }}</button>
            @endforeach
            <button type="button" wire:click="$toggle('subscribedOnly')" aria-pressed="{{ $subscribedOnly ? 'true' : 'false' }}" class="{{ $chip }} {{ $subscribedOnly ? 'bg-sage border-sage text-white' : $off }}">{{ __('Available in our subscriptions') }}</button>
            <label class="ml-auto flex shrink-0 items-center gap-2 text-[13px] text-muted">
                <span>{{ __('Sort') }}</span>
                <select wire:model.live="sort" class="h-9 rounded-full border border-field bg-surface pl-3 pr-8 text-[14px] font-medium text-ink focus:border-ink focus:outline-none focus:ring-1 focus:ring-ink">
                    @foreach (LibrarySort::cases() as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </div>

    @if ($total === 0)
    <x-ui.card class="px-5 py-8 text-center">
        <p class="font-fraunces text-[20px] font-semibold text-ink">{{ __('The library is empty') }}</p>
        <p class="mt-1 text-[14px] text-muted">{{ __('Add your first film or series with the “Add title” button.') }}</p>
    </x-ui.card>
    @elseif ($this->shown->isEmpty())
    <x-ui.card class="px-5 py-8 text-center">
        <p class="font-fraunces text-[20px] font-semibold text-ink">{{ __('No titles in this view') }}</p>
        <p class="mt-1 text-[14px] text-muted">{{ __('Change the tab, the filters or the search.') }}</p>
    </x-ui.card>
    @else
    <div class="grid grid-cols-2 gap-x-3 gap-y-5 sm:grid-cols-3 lg:grid-cols-4 lg:gap-x-4 lg:gap-y-7 xl:grid-cols-6">
        @foreach ($this->shown as $title)
        <x-movies.tile :title="$title" :services="$title->subscriptionServices($this->subscribedIds)" wire:key="title-{{ $title->id }}" />
        @endforeach
    </div>
    @endif

    <x-movies.attribution />

    <livewire:movies.drawer />
</section>
