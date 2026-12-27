<?php

use App\Models\MovieRecommendation;
use App\Models\MovieService;
use App\Movies\Library;
use App\Movies\MovieSourceUnavailable;
use App\Movies\Recommendations;
use App\Movies\RecommendationSection;
use App\Movies\Shelf;
use App\Movies\TitleAlreadyInLibrary;
use App\Movies\Tmdb\TmdbClient;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Suggestions of films and series by section; each can go to the library or be dismissed for good.
 */
new #[Layout('layouts::app')] class extends Component {
    private const PAGE = 12;

    /** @var array<string, int> how many cards each section shows */
    public array $shown = [];

    /** The first visit computes the lists; until that is done the page says it is picking titles. */
    public bool $loaded = false;

    public ?string $error = null;

    /**
     * The last decision, to open or undo; a library id means the title was added, none that it was dismissed.
     *
     * @var array{ref: string, title: string, id: int|null, shelf: string|null}|null
     */
    public ?array $last = null;

    public function mount(): void
    {
        $this->shown = array_fill_keys(array_column(RecommendationSection::cases(), 'value'), self::PAGE);
    }

    public function render()
    {
        return $this->view()->title(__('Recommendations'));
    }

    #[Computed]
    public function configured(): bool
    {
        return app(TmdbClient::class)->configured();
    }

    /**
     * @return array<string, Collection<int, MovieRecommendation>>
     */
    #[Computed]
    public function sections(): array
    {
        return app(Recommendations::class)->sections();
    }

    /** Called once the page is on screen: nothing computed yet means the first visit, so compute now. */
    public function firstLoad(): void
    {
        if ($this->configured && app(Recommendations::class)->computedAt() === null) {
            $this->refresh();
        }
        $this->loaded = true;
    }

    public function refresh(): void
    {
        $this->attempt(static fn () => app(Recommendations::class)->rebuild());
        $this->loaded = true;
    }

    public function more(string $section): void
    {
        if (isset($this->shown[$section])) {
            $this->shown[$section] += self::PAGE;
        }
    }

    /** Puts the title into the library on the chosen shelf: still ahead or already watched. */
    public function add(string $ref, string $shelf): void
    {
        $rec = $this->find($ref);
        $target = Shelf::tryFrom($shelf);
        if ($rec === null || $target === null) {
            return;
        }
        $id = null;
        $added = $this->attempt(static function () use ($rec, $target, &$id): void {
            $id = app(Library::class)->add($rec->media_type, $rec->tmdb_id, $target)->id;
        });
        if ($added) {
            $this->last = ['ref' => $ref, 'title' => $rec->title, 'id' => $id, 'shelf' => $target->label()];
        }
    }

    /** A dismissed title does not come back in the recommendations until it is restored. */
    public function dismiss(string $ref): void
    {
        $rec = $this->find($ref);
        if ($rec === null) {
            return;
        }
        $this->error = null;
        app(Recommendations::class)->dismiss($rec->media_type, $rec->tmdb_id, $rec->title);
        $this->last = ['ref' => $ref, 'title' => $rec->title, 'id' => null, 'shelf' => null];
        unset($this->sections);
    }

    public function restore(int $dismissalId): void
    {
        $dismissal = app(Recommendations::class)->dismissed()->firstWhere('id', $dismissalId);
        if ($dismissal === null) {
            return;
        }
        app(Recommendations::class)->restore($dismissal->media_type, $dismissal->tmdb_id);
        if (($this->last['ref'] ?? null) === $dismissal->media_type->value.'-'.$dismissal->tmdb_id) {
            $this->last = null;
        }
        unset($this->sections);
    }

    public function undoDismiss(): void
    {
        $rec = MovieRecommendation::query()->get()
            ->first(fn (MovieRecommendation $rec): bool => $rec->reference() === ($this->last['ref'] ?? null));
        if ($rec !== null) {
            app(Recommendations::class)->restore($rec->media_type, $rec->tmdb_id);
        }
        $this->last = null;
        unset($this->sections);
    }

    /**
     * Runs an action that reaches the film database and turns its failure into a message on the page.
     */
    private function attempt(callable $action): bool
    {
        $this->error = null;
        try {
            $action();

            return true;
        } catch (MovieSourceUnavailable|TitleAlreadyInLibrary $e) {
            $this->error = $e->getMessage();

            return false;
        } finally {
            unset($this->sections);
        }
    }

    private function find(string $ref): ?MovieRecommendation
    {
        foreach ($this->sections as $recs) {
            $rec = $recs->first(static fn (MovieRecommendation $rec): bool => $rec->reference() === $ref);
            if ($rec !== null) {
                return $rec;
            }
        }

        return null;
    }
}; ?>

@php
$service = app(Recommendations::class);
$computedAt = $service->computedAt();
$dismissed = $service->dismissed();
$subscribed = MovieService::subscribedIds();
@endphp
<section class="w-full space-y-5 lg:max-w-[1180px] lg:space-y-8" wire:init="firstLoad">
    <div class="space-y-3">
        <x-ui.page-header :title="__('Films and series')">
            @if ($this->configured)
            <x-ui.pill variant="outline" :icon="false" wire:click="refresh" wire:loading.attr="disabled" wire:target="refresh, firstLoad" class="disabled:opacity-45">
                <span wire:loading.remove wire:target="refresh, firstLoad">{{ __('Refresh') }}</span>
                <span wire:loading wire:target="refresh, firstLoad">{{ __('Computing…') }}</span>
            </x-ui.pill>
            @endif
        </x-ui.page-header>
        <x-movies.nav current="movies.recommendations" />
        <p class="text-[14px] text-muted">
            {{ __('Films and series picked for your library') }}@if ($computedAt) · {{ __('computed :when', ['when' => $computedAt->locale(app()->getLocale())->translatedFormat('j M Y, H:i')]) }}@endif
            @if ($subscribed === []) · <a href="{{ route('movies.services') }}" wire:navigate class="font-semibold text-terracotta">{{ __('tick your subscriptions') }}</a>@endif
        </p>
    </div>

    @unless ($this->configured)
    <x-movies.missing-key />
    @endunless

    @if ($error)
    <div role="alert" class="rounded-[14px] border border-today-border bg-today px-3.5 py-3 text-[14px] font-medium text-today-ink">{{ $error }}</div>
    @endif

    @if ($last)
    <div role="status" class="flex items-center gap-3 rounded-[14px] bg-sage-light px-3.5 py-3 text-[14px] text-forest">
        <span class="min-w-0 flex-1">
            @if ($last['id'])
            {{ __('Added “:title” to “:shelf”.', ['title' => $last['title'], 'shelf' => $last['shelf']]) }}
            @else
            {{ __('Dismissed ":title" – it will not come back in the recommendations.', ['title' => $last['title']]) }}
            @endif
        </span>
        @if ($last['id'])
        <a href="{{ route('movies.show', $last['id']) }}" wire:navigate class="shrink-0 text-[14px] font-semibold text-terracotta">{{ __('Open') }}</a>
        @else
        <button type="button" wire:click="undoDismiss" wire:loading.attr="disabled" class="shrink-0 text-[14px] font-semibold text-terracotta">{{ __('Undo') }}</button>
        @endif
    </div>
    @endif

    @if ($this->configured && ! $loaded && $computedAt === null)
    <x-ui.card class="px-4 py-8 text-center">
        <p class="font-fraunces text-[20px] font-semibold text-ink">{{ __('Picking titles…') }}</p>
        <p class="mt-1 text-[14px] text-muted">{{ __('The first computation takes a while.') }}</p>
    </x-ui.card>
    @elseif ($this->configured || $computedAt !== null)
    @foreach (RecommendationSection::cases() as $section)
    @php($items = $this->sections[$section->value])
    <div class="space-y-3" wire:key="section-{{ $section->value }}">
        <div>
            <h2 class="flex items-baseline gap-2 font-fraunces text-[22px] font-semibold text-ink">
                {{ $section->label() }}
                <span class="font-sans text-[14px] font-medium text-muted">{{ $items->count() }}</span>
            </h2>
            <p class="text-[13px] text-muted">{{ $section->hint() }}</p>
        </div>
        @if ($items->isEmpty())
        <p class="text-[14px] text-muted">
            {{ $section === RecommendationSection::ForYou ? __('Nothing yet – rate a few watched titles 7 or higher or add titles you want to watch, then press "Refresh".') : __('No suggestions – press "Refresh".') }}
        </p>
        @else
        <div class="grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 lg:grid-cols-4 lg:gap-x-4 xl:grid-cols-6">
            @foreach ($items->take($shown[$section->value]) as $rec)
            <x-movies.rec-card :rec="$rec" :services="$rec->subscriptionServices($subscribed)" :can-add="$this->configured" wire:key="rec-{{ $section->value }}-{{ $rec->reference() }}" />
            @endforeach
        </div>
        @endif
        @if ($items->count() > $shown[$section->value])
        <div class="flex justify-center">
            <button type="button" wire:click="more('{{ $section->value }}')" class="inline-flex h-10 items-center rounded-full border border-field bg-surface px-4 text-[14px] font-semibold text-ink">{{ __('Show more') }}</button>
        </div>
        @endif
    </div>
    @endforeach
    @endif

    @if ($dismissed->isNotEmpty())
    <x-ui.card>
        <div x-data="{ open: false }">
            <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="flex min-h-[52px] w-full items-center gap-2 px-3.5 text-left text-[15px] font-semibold text-ink">
                <span class="flex-1">{{ __('Dismissed') }} ({{ $dismissed->count() }})</span>
                <x-icon.chevron-down class="size-[18px] text-muted transition-transform" x-bind:class="open ? 'rotate-180' : ''" />
            </button>
            <ul x-show="open" style="display: none">
                @foreach ($dismissed as $item)
                <li wire:key="dismissed-{{ $item->id }}" class="flex min-h-[52px] items-center gap-3 border-t border-divider px-3.5 py-2">
                    <span class="min-w-0 flex-1 text-[15px] text-ink">{{ $item->title }}</span>
                    <span class="shrink-0 text-[13px] text-muted">{{ $item->created_at?->locale(app()->getLocale())->translatedFormat('j M Y') }}</span>
                    <button type="button" wire:click="restore({{ $item->id }})" wire:loading.attr="disabled" class="shrink-0 text-[14px] font-semibold text-terracotta">{{ __('Restore') }}</button>
                </li>
                @endforeach
            </ul>
        </div>
    </x-ui.card>
    @endif

    <x-movies.attribution />

    <livewire:movies.drawer recommending />
</section>
