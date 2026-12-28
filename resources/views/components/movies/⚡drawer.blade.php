<?php

use App\Models\MovieRecommendation;
use App\Models\MovieService;
use App\Models\MovieTitle;
use App\Movies\Library;
use App\Movies\MediaType;
use App\Movies\MovieSourceUnavailable;
use App\Movies\Shelf;
use App\Movies\Viewer;
use App\Movies\ViewerState;
use App\Movies\Viewing;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Details of one film or series, sliding in over the library or the recommendations. The
 * browser opens the shell at once and asks for the title with show(). A library title comes
 * from the database (one added without its details gets them now) and its status and ratings
 * are changed in place; any other title is read
 * from the film database on the spot (the answer is remembered for a day) and, on the
 * recommendations, can be added or dismissed from here.
 */
new class extends Component {
    public const EVENT_CHANGED = 'movies-changed';

    /** Reference of the shown title, e.g. "movie-603". */
    #[Locked]
    public ?string $ref = null;

    /** On the recommendations page the panel offers the decisions about a suggested title. */
    #[Locked]
    public bool $recommending = false;

    public ?string $error = null;

    #[Computed]
    public function title(): ?MovieTitle
    {
        [$type, $tmdbId] = $this->target();
        if ($type === null) {
            return null;
        }

        try {
            $title = app(Library::class)->find($type, $tmdbId);
            if ($title === null) {
                return app(Library::class)->preview($type, $tmdbId);
            }
            app(Library::class)->complete($title);

            return $title;
        } catch (MovieSourceUnavailable $e) {
            $this->error = $e->getMessage();

            return null;
        }
    }

    public function show(string $ref): void
    {
        $this->error = null;
        $this->resetErrorBag();
        $this->ref = $ref;
        unset($this->title);
    }

    /** Puts the library title on a shelf: both viewers' states at once. */
    public function preset(string $shelf): void
    {
        $target = Shelf::tryFrom($shelf);
        if ($target !== null) {
            $this->change(static fn (MovieTitle $title) => app(Viewing::class)->shelve($title, $target));
        }
    }

    /** Sets one viewer's state; an empty state means the viewer has none. */
    public function setState(string $viewer, string $state): void
    {
        $who = Viewer::tryFrom($viewer);
        if ($who !== null) {
            $this->change(static fn (MovieTitle $title) => app(Viewing::class)
                ->setState($title, $who, ViewerState::tryFrom($state)));
        }
    }

    /** Gives a viewer's rating; the rating already given, tapped again, is taken back. */
    public function rate(string $viewer, int $score): void
    {
        $who = Viewer::tryFrom($viewer);
        $this->resetErrorBag('rating');
        if ($who === null) {
            return;
        }
        $this->change(function (MovieTitle $title) use ($who, $score): void {
            if (! app(Viewing::class)->rate($title, $who, $score)) {
                $this->addError('rating', __('A rating is a whole number from 1 to 10.'));
            }
        });
    }

    /**
     * Changes the shown title when it is a library one and tells the page behind to read its list again.
     */
    private function change(Closure $action): void
    {
        $title = $this->title;
        if ($title === null || ! $title->exists) {
            return;
        }
        $action($title);
        unset($this->title);
        $this->dispatch(self::EVENT_CHANGED);
    }

    /**
     * @return array{MediaType|null, int}
     */
    private function target(): array
    {
        $type = MediaType::tryFrom(Str::before((string) $this->ref, '-'));
        $tmdbId = (int) Str::after((string) $this->ref, '-');

        return $type !== null && $tmdbId > 0 ? [$type, $tmdbId] : [null, 0];
    }
};
?>

@use('App\Movies\MovieSeeds')
@use('App\Movies\Poster')
@php
    $title = $this->title;
    $error = $this->error;
    $inLibrary = $title?->exists ?? false;
    $subscribed = MovieService::subscribedIds();
    $ours = $title?->subscriptionServices($subscribed) ?? [];
    $rec = $recommending && $title !== null && ! $inLibrary
        ? MovieRecommendation::query()->where('tmdb_id', $title->tmdb_id)->where('media_type', $title->media_type)->get()
        : collect();
    $reasons = $rec->flatMap(fn (MovieRecommendation $row) => MovieSeeds::reasons($row->seeds))->unique()->values();
    $skeleton = 'animate-pulse rounded-[10px] bg-sand';
@endphp

<div
    x-data="movieDrawer"
    x-on:movie-drawer-open.window="show($event.detail)"
    x-on:popstate.window="sync()"
    x-on:keydown.escape.window="open && close()">
    <button
        type="button"
        x-show="open"
        x-transition.opacity.duration.200ms
        x-on:click="close()"
        style="display: none"
        tabindex="-1"
        aria-label="{{ __('Close') }}"
        class="fixed inset-0 z-50 cursor-default bg-[rgba(31,27,22,0.42)]"></button>

    <aside
        x-show="open"
        x-trap="open"
        x-transition:enter="transition duration-200 ease-out"
        x-transition:enter-start="translate-y-full lg:translate-x-full lg:translate-y-0"
        x-transition:enter-end="translate-x-0 translate-y-0"
        x-transition:leave="transition duration-150 ease-in"
        x-transition:leave-start="translate-x-0 translate-y-0"
        x-transition:leave-end="translate-y-full lg:translate-x-full lg:translate-y-0"
        style="display: none"
        role="dialog"
        aria-modal="true"
        aria-label="{{ __('Title details') }}"
        class="fixed inset-x-0 bottom-0 z-50 flex h-[94dvh] flex-col overscroll-contain rounded-t-[24px] bg-cream shadow-[0_-12px_40px_rgba(31,27,22,0.22)] lg:inset-y-0 lg:left-auto lg:right-0 lg:h-auto lg:w-[480px] lg:rounded-none lg:border-l lg:border-line lg:shadow-[-24px_0_60px_rgba(31,27,22,0.22)]">
        <div class="mt-2 h-1 w-9 shrink-0 self-center rounded bg-field lg:hidden"></div>
        <div class="flex shrink-0 items-center gap-2 px-4 pt-1 lg:px-5 lg:pt-3">
            <h2 autofocus tabindex="-1" class="min-w-0 flex-1 truncate font-fraunces text-[20px] font-semibold text-ink outline-none">{{ __('Title details') }}</h2>
            @if ($inLibrary)
            <a href="{{ route('movies.show', $title) }}" wire:navigate x-show="! loading" class="hidden min-h-11 items-center gap-1 px-2 text-[14px] font-semibold text-terracotta lg:inline-flex">
                {{ __('Open the card') }} <x-icon.arrow-up-right class="size-4" />
            </a>
            @endif
            <button type="button" x-on:click="close()" aria-label="{{ __('Close') }}" class="-mr-2.5 flex size-11 shrink-0 items-center justify-center text-ink">
                <x-icon.x class="size-[18px]" />
            </button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pb-6 pt-2 lg:px-5">
            <div x-show="loading" aria-hidden="true" class="space-y-4">
                <div class="flex gap-4">
                    <span class="relative block aspect-[2/3] w-[104px] shrink-0 overflow-hidden rounded-[14px] bg-sand">
                        <template x-if="preview.poster">
                            <img x-bind:src="preview.poster" alt="" class="absolute inset-0 size-full object-cover">
                        </template>
                    </span>
                    <div class="min-w-0 flex-1 space-y-2.5">
                        <p x-show="preview.title" x-text="preview.title" class="font-fraunces text-[24px] font-semibold leading-[1.15] tracking-[-0.01em] text-ink"></p>
                        <div x-show="! preview.title" class="{{ $skeleton }} h-7 w-4/5"></div>
                        <div class="{{ $skeleton }} h-4 w-3/5"></div>
                        <div class="{{ $skeleton }} h-4 w-4/5"></div>
                        <p class="text-[13px] text-muted">{{ __('Fetching the details…') }}</p>
                    </div>
                </div>
                <div class="{{ $skeleton }} h-24 rounded-[20px]!"></div>
                <div class="{{ $skeleton }} h-44 rounded-[20px]!"></div>
                <div class="{{ $skeleton }} h-40 rounded-[20px]!"></div>
            </div>

            <div x-show="! loading" wire:key="drawer-title-{{ $ref ?? 'none' }}">
                @if ($title !== null)
                <div class="space-y-4">
                    <div class="flex gap-4">
                        <x-movies.poster :path="$title->poster_path" title="" class="w-[104px] shrink-0 self-start" />
                        <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                            <h3 class="font-fraunces text-[24px] font-semibold leading-[1.15] tracking-[-0.01em] text-ink">{{ $title->title }}</h3>
                            @if ($title->original_title && $title->original_title !== $title->title)
                            <p class="text-[13px] text-muted">{{ $title->original_title }}</p>
                            @endif
                            @if ($inLibrary)
                            <x-movies.shelves :title="$title" class="pt-0.5" />
                            @endif
                            @if ($ours !== [])
                            <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-forest"><span class="font-semibold">{{ __('In your subscription:') }}</span><x-movies.services :services="$ours" /></p>
                            @endif
                            @foreach ($reasons as $reason)
                            <p class="text-[13px] font-medium leading-snug text-forest">{{ $reason }}</p>
                            @endforeach
                        </div>
                    </div>

                    <x-movies.facts :title="$title" />

                    <a href="{{ $title->trailerUrl() }}" target="_blank" rel="noopener noreferrer" class="flex h-11 w-full items-center justify-center gap-2 rounded-[14px] bg-terracotta px-4 text-[15px] font-semibold text-white transition-colors hover:bg-terracotta-dark"><span aria-hidden="true">▶</span>{{ __('Trailer') }}</a>

                    @if ($inLibrary)
                    <x-movies.status-picker :title="$title" />
                    <x-movies.own-ratings :title="$title" />
                    @endif

                    <x-movies.ratings :title="$title" compact />

                    @if ($title->overview)
                    <x-games.card.section :title="__('Plot')">
                        <p class="text-[15px] leading-relaxed text-ink-soft">{{ $title->overview }}</p>
                    </x-games.card.section>
                    @endif

                    <x-movies.where-to-watch :title="$title" :subscribed="$subscribed" />

                    @if ($inLibrary && $title->notes)
                    <x-games.card.section :title="__('Notes')">
                        <p class="whitespace-pre-line text-[14px] text-ink-soft">{{ $title->notes }}</p>
                    </x-games.card.section>
                    @endif

                    <x-movies.attribution />
                </div>
                @elseif ($error)
                <x-ui.card class="px-5 py-8 text-center">
                    <p class="font-fraunces text-[20px] font-semibold text-ink">{{ __('The details could not be fetched') }}</p>
                    <p role="alert" class="mt-1 text-[14px] text-muted">{{ $error }}</p>
                    <button type="button" wire:click="show('{{ $ref }}')" class="mt-3 text-[14px] font-semibold text-terracotta">{{ __('Try again') }}</button>
                </x-ui.card>
                @endif
            </div>
        </div>

        <div class="flex shrink-0 gap-2 border-t border-line bg-surface px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] @if ($inLibrary || ! $recommending) lg:hidden @endif">
            @if ($recommending && $title !== null && ! $inLibrary)
            <x-movies.mark :ref="$ref" :title="$title->title" then="close()" x-show="! loading" class="min-w-0 flex-1" />
            @else
            <button type="button" x-on:click="close()" class="h-12 flex-1 rounded-[14px] border border-field bg-surface text-[15px] font-semibold text-ink">{{ __('Close') }}</button>
            @if ($inLibrary)
            <a href="{{ route('movies.show', $title) }}" wire:navigate class="inline-flex h-12 flex-1 items-center justify-center gap-1.5 rounded-[14px] bg-terracotta text-[15px] font-semibold text-white">
                {{ __('Open the card') }} <x-icon.arrow-up-right class="size-4" />
            </a>
            @endif
            @endif
        </div>
    </aside>
</div>

@script
<script>
    const PARAM = 'film';
    const LOCK = 'overflow-hidden';

    Alpine.data('movieDrawer', () => ({
        open: false,
        loading: false,
        wanted: null,
        shown: null,
        pushed: false,
        preview: {},

        init() {
            this.sync();
        },
        destroy() {
            document.documentElement.classList.remove(LOCK);
        },

        urlRef() {
            return new URLSearchParams(window.location.search).get(PARAM) || null;
        },
        address(ref) {
            const params = new URLSearchParams(window.location.search);
            ref ? params.set(PARAM, ref) : params.delete(PARAM);
            const search = params.toString();

            return window.location.pathname + (search ? '?' + search : '');
        },

        sync() {
            const ref = this.urlRef();
            ref ? this.load(ref, {}) : this.hide();
        },
        show(title) {
            window.history.pushState(window.history.state, '', this.address(title.ref));
            this.pushed = true;
            this.load(title.ref, title);
        },
        async load(ref, preview) {
            this.open = true;
            document.documentElement.classList.add(LOCK);
            this.wanted = ref;
            if (this.shown !== ref) {
                this.preview = preview;
                this.loading = true;
            }
            await this.$wire.show(ref);
            if (this.wanted === ref) {
                this.shown = ref;
                this.loading = false;
            }
        },
        close() {
            if (this.pushed) {
                window.history.back();

                return;
            }
            window.history.replaceState(window.history.state, '', this.address(null));
            this.hide();
        },
        hide() {
            this.open = false;
            this.pushed = false;
            this.shown = null;
            document.documentElement.classList.remove(LOCK);
        },
    }));
</script>
@endscript
