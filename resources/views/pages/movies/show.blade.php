<?php

use App\Models\MovieService;
use App\Models\MovieTitle;
use App\Movies\Library;
use App\Movies\MovieSourceUnavailable;
use App\Movies\Shelf;
use App\Movies\Viewer;
use App\Movies\ViewerState;
use App\Movies\Viewing;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Card of one film or series: facts and ratings from outside, where to watch, the two
 * viewers' states and ratings, the day it was watched and notes. Every change saves at once.
 */
new #[Layout('layouts::app')] class extends Component {
    public MovieTitle $movie;

    public string $watchedOn = '';

    public string $notes = '';

    public ?string $error = null;

    public bool $refreshed = false;

    /** A title added without its details gets them when its card is opened. */
    public function mount(MovieTitle $movie): void
    {
        app(Library::class)->complete($movie);
        $this->movie = $movie;
        $this->watchedOn = $movie->watched_on?->toDateString() ?? '';
        $this->notes = (string) $movie->notes;
    }

    public function render()
    {
        return $this->view()->title($this->movie->title);
    }

    /** Puts the title on a shelf: both viewers' states at once. */
    public function preset(string $shelf): void
    {
        $target = Shelf::tryFrom($shelf);
        if ($target !== null) {
            app(Viewing::class)->shelve($this->movie, $target);
            $this->watchedOn = $this->movie->watched_on?->toDateString() ?? '';
        }
    }

    /** Sets one viewer's state; an empty state means the viewer has none. */
    public function setState(string $viewer, string $state): void
    {
        $who = Viewer::tryFrom($viewer);
        if ($who !== null) {
            app(Viewing::class)->setState($this->movie, $who, ViewerState::tryFrom($state));
            $this->watchedOn = $this->movie->watched_on?->toDateString() ?? '';
        }
    }

    /** Gives a viewer's rating; the rating already given, tapped again, is taken back. */
    public function rate(string $viewer, int $score): void
    {
        $who = Viewer::tryFrom($viewer);
        $this->resetErrorBag('rating');
        if ($who !== null && ! app(Viewing::class)->rate($this->movie, $who, $score)) {
            $this->addError('rating', __('A rating is a whole number from 1 to 10.'));
        }
    }

    public function updatedWatchedOn(): void
    {
        $this->resetErrorBag('watchedOn');
        $this->validate(['watchedOn' => 'nullable|date_format:Y-m-d|before_or_equal:today']);
        $this->movie->update(['watched_on' => $this->watchedOn === '' ? null : $this->watchedOn]);
    }

    public function updatedNotes(): void
    {
        $this->movie->update(['notes' => trim($this->notes) === '' ? null : trim($this->notes)]);
    }

    public function refreshData(): void
    {
        $this->error = null;
        $this->refreshed = false;
        try {
            app(Library::class)->refresh($this->movie);
            $this->refreshed = true;
        } catch (MovieSourceUnavailable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function delete(): void
    {
        $this->movie->delete();
        $this->redirectRoute('movies.index', navigate: true);
    }
}; ?>

@use('App\Movies\Poster')
@php
$subscribed = MovieService::subscribedIds();
$ours = $movie->subscriptionServices($subscribed);
@endphp
<section class="w-full space-y-4 lg:max-w-[1180px]">
    <div class="flex items-center justify-between gap-3">
        <x-ui.back-button :href="route('movies.index')" :label="__('Films and series')" />
    </div>

    @if ($error)
    <p role="alert" class="rounded-[14px] bg-today px-3.5 py-2.5 text-[14px] font-medium text-today-ink">{{ $error }}</p>
    @endif

    <div class="grid grid-cols-[116px_minmax(0,1fr)] items-start gap-x-4 gap-y-3 lg:grid-cols-[220px_minmax(0,1fr)] lg:gap-x-8">
        <x-movies.poster :path="$movie->poster_path" :title="$movie->title" :size="Poster::CARD" />
        <div class="min-w-0 space-y-2.5 lg:space-y-3.5 lg:pt-2">
            <div>
                <h1 data-large-title class="font-fraunces text-[26px] font-semibold leading-tight tracking-[-0.01em] text-ink lg:text-[36px]">{{ $movie->title }}</h1>
                @if ($movie->original_title && $movie->original_title !== $movie->title)
                <p class="text-[14px] text-muted">{{ $movie->original_title }}</p>
                @endif
            </div>
            <x-movies.facts :title="$movie" />
            <x-movies.shelves :title="$movie" />
            @if ($ours !== [])
            <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-forest"><span class="font-semibold">{{ __('In your subscription:') }}</span><x-movies.services :services="$ours" /></p>
            @endif
            <div class="hidden flex-wrap items-center gap-2 pt-1 lg:flex">
                <a href="{{ $movie->trailerUrl() }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-10 items-center gap-1.5 rounded-full bg-terracotta px-4 text-[14px] font-semibold text-white transition-colors hover:bg-terracotta-dark"><span aria-hidden="true">▶</span>{{ __('Trailer') }}</a>
            </div>
        </div>
    </div>

    <a href="{{ $movie->trailerUrl() }}" target="_blank" rel="noopener noreferrer" class="flex h-12 w-full items-center justify-center gap-2 rounded-[14px] bg-terracotta px-4 text-[15px] font-semibold text-white lg:hidden"><span aria-hidden="true">▶</span>{{ __('Trailer') }}</a>

    <x-movies.ratings :title="$movie" />

    <div class="space-y-4 lg:grid lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:items-start lg:gap-5 lg:space-y-0">
        <div class="space-y-4">
            <x-movies.status-picker :title="$movie" />

            <x-movies.own-ratings :title="$movie" />

            <x-games.card.section :title="__('Watched on')">
                <x-ui.text-input type="date" wire:model.live="watchedOn" max="{{ now()->toDateString() }}" aria-label="{{ __('Watched on') }}" class="w-full lg:max-w-[220px]" />
                @error('watchedOn')
                <p role="alert" class="text-[13px] font-medium text-terracotta">{{ $message }}</p>
                @enderror
            </x-games.card.section>

            <x-games.card.section :title="__('Notes')">
                <x-ui.textarea rows="3" wire:model.blur="notes" aria-label="{{ __('Notes') }}" placeholder="{{ __('Saved when you leave the field') }}" />
            </x-games.card.section>
        </div>

        <div class="space-y-4">
            @if ($movie->overview)
            <x-games.card.section :title="__('Plot')">
                <p class="text-[15px] leading-relaxed text-ink-soft">{{ $movie->overview }}</p>
            </x-games.card.section>
            @endif

            <x-movies.where-to-watch :title="$movie" :subscribed="$subscribed" />

            <x-games.card.section :title="__('Data')">
                <x-slot:action>
                    <x-games.card.link-button wire:click="refreshData" wire:loading.attr="disabled" wire:target="refreshData">
                        <span wire:loading.remove wire:target="refreshData">{{ __('Refresh from the film database') }}</span>
                        <span wire:loading wire:target="refreshData">{{ __('Refreshing…') }}</span>
                    </x-games.card.link-button>
                </x-slot:action>
                <p class="text-[13px] text-muted">
                    @if ($refreshed)<span class="font-semibold text-forest">{{ __('Refreshed.') }}</span>@endif
                    {{ __('Added :date', ['date' => $movie->created_at?->locale(app()->getLocale())->translatedFormat('j M Y')]) }}@if ($movie->refreshed_at) · {{ __('data from :date', ['date' => $movie->refreshed_at->locale(app()->getLocale())->translatedFormat('j M Y, H:i')]) }}@endif
                </p>
                <x-ui.delete-footer :name="$movie->title" action="delete" :delete-label="__('Delete from the library')" />
            </x-games.card.section>
        </div>
    </div>

    <x-movies.attribution />
</section>
