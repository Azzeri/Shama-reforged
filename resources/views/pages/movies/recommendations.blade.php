<?php

use App\Models\MovieRecommendation;
use App\Models\MovieService;
use App\Models\MovieTitle;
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
use Livewire\Attributes\Renderless;
use Livewire\Component;

use function Illuminate\Support\defer;

/**
 * Suggestions of films and series by section; each can go to the library or be dismissed for good.
 * A decision is one tap: the browser hides the card at once and sends the decisions one after
 * another without having the page drawn again; the lists are read anew when the taps stop.
 */
new #[Layout('layouts::app')] class extends Component {
    private const PAGE = 12;

    private const ID = 'id';

    private const ERROR = 'error';

    /** @var array<string, int> how many cards each section shows */
    public array $shown = [];

    /** The first visit computes the lists; until that is done the page says it is picking titles. */
    public bool $loaded = false;

    public ?string $error = null;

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

    /**
     * Puts the title into the library on the chosen shelf, from what the suggestion already
     * holds: nothing is asked of the film database before the answer. The details are read
     * once the answer has gone out. The browser has hidden the card already, so nothing is drawn.
     *
     * @return array{id?: int, error?: string}
     */
    #[Renderless]
    public function add(string $ref, string $shelf): array
    {
        $suggestion = app(Recommendations::class)->suggestion($ref);
        $target = Shelf::tryFrom($shelf);
        if ($suggestion === null || $target === null) {
            return [self::ERROR => __('This title is no longer among the recommendations.')];
        }

        try {
            $id = app(Library::class)->addSuggested($suggestion, $target)->id;
        } catch (TitleAlreadyInLibrary $e) {
            return [self::ERROR => $e->getMessage()];
        }
        defer(static function () use ($id): void {
            $title = MovieTitle::query()->find($id);
            if ($title !== null) {
                app(Library::class)->complete($title);
            }
        });

        return [self::ID => $id];
    }

    /**
     * A dismissed title does not come back in the recommendations until it is restored.
     *
     * @return array{error?: string}
     */
    #[Renderless]
    public function dismiss(string $ref): array
    {
        $suggestion = app(Recommendations::class)->suggestion($ref);
        if ($suggestion === null) {
            return [self::ERROR => __('This title is no longer among the recommendations.')];
        }
        app(Recommendations::class)->dismiss($suggestion->media_type, $suggestion->tmdb_id, $suggestion->title);

        return [];
    }

    /** Takes the last decision back: the added title leaves the library, the dismissed one returns. */
    #[Renderless]
    public function undo(string $ref): void
    {
        $suggestion = app(Recommendations::class)->suggestion($ref);
        if ($suggestion === null) {
            return;
        }
        app(Library::class)->find($suggestion->media_type, $suggestion->tmdb_id)?->delete();
        app(Recommendations::class)->restore($suggestion->media_type, $suggestion->tmdb_id);
    }

    public function restore(int $dismissalId): void
    {
        $dismissal = app(Recommendations::class)->dismissed()->firstWhere('id', $dismissalId);
        if ($dismissal !== null) {
            app(Recommendations::class)->restore($dismissal->media_type, $dismissal->tmdb_id);
        }
        unset($this->sections);
    }

    /**
     * Runs an action that reaches the film database and turns its failure into a message on the page.
     */
    private function attempt(callable $action): void
    {
        $this->error = null;
        try {
            $action();
        } catch (MovieSourceUnavailable $e) {
            $this->error = $e->getMessage();
        } finally {
            unset($this->sections);
        }
    }
}; ?>

@php
$service = app(Recommendations::class);
$computedAt = $service->computedAt();
$dismissed = $service->dismissed();
$subscribed = MovieService::subscribedIds();
$texts = [
    'added' => __('Added “:title” to “:shelf”.'),
    'dismissed' => __('Dismissed ":title" – it will not come back in the recommendations.'),
    'failed' => __('Could not save the changes. Try again.'),
    'shelves' => collect(Shelf::cases())->mapWithKeys(fn (Shelf $shelf): array => [$shelf->value => $shelf->label()]),
];
@endphp
<section class="w-full space-y-5 lg:max-w-[1180px] lg:space-y-8" wire:init="firstLoad" x-data="recommendationMarks(@js($texts))">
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

    <div x-show="failure" style="display: none" role="alert" class="rounded-[14px] border border-today-border bg-today px-3.5 py-3 text-[14px] font-medium text-today-ink" x-text="failure"></div>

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
                <span class="font-sans text-[14px] font-medium text-muted" x-text="left('{{ $section->value }}', {{ $items->count() }})">{{ $items->count() }}</span>
            </h2>
            <p class="text-[13px] text-muted">{{ $section->hint() }}</p>
        </div>
        @if ($items->isEmpty())
        <p class="text-[14px] text-muted">
            {{ $section === RecommendationSection::ForYou ? __('Nothing yet – rate a few watched titles 7 or higher or add titles you want to watch, then press "Refresh".') : __('No suggestions – press "Refresh".') }}
        </p>
        @else
        <div data-section="{{ $section->value }}" class="grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 lg:grid-cols-4 lg:gap-x-4 xl:grid-cols-6">
            @foreach ($items->take($shown[$section->value]) as $rec)
            <x-movies.rec-card :rec="$rec" :services="$rec->subscriptionServices($subscribed)" wire:key="rec-{{ $section->value }}-{{ $rec->reference() }}" />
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

    <template x-if="last">
        <div role="status" aria-live="polite"
            class="fixed inset-x-4 z-40 mx-auto flex max-w-xl items-center gap-1 rounded-2xl bg-ink py-1.5 pl-4 pr-1.5 min-h-[52px] text-[14px] leading-snug text-cream shadow-[0_6px_20px_rgba(31,27,22,0.25)] bottom-[calc(5.5rem+env(safe-area-inset-bottom))] lg:bottom-6 lg:left-[320px]">
            <span class="min-w-0 flex-1" x-text="message(last)"></span>
            <a x-show="last.id" x-bind:href="@js(route('movies.show', '__id__')).replace('__id__', last.id)" wire:navigate class="flex h-10 shrink-0 items-center rounded-xl px-2.5 text-[14px] font-semibold text-cream">{{ __('Open') }}</a>
            <button type="button" x-on:click="undo()" class="h-10 shrink-0 rounded-xl px-2.5 text-[14px] font-semibold text-[#F4C7B9] dark:text-terracotta">{{ __('Undo') }}</button>
        </div>
    </template>
</section>

@script
<script>
    const IDLE = 900;

    /**
     * One-tap decisions about suggestions. A tap hides the card at once; the decisions go to the
     * server one after another, so none is lost however fast they come, and the server draws
     * nothing for them. When the taps stop the page reads its lists anew, which fills the
     * freed places. A refused decision brings its card back with the reason.
     *
     * The page's $wire is kept from init(): inside a method "this.$wire" is the component of the
     * tapped button, which is the details panel for its buttons and nothing once the notice is gone.
     */
    Alpine.data('recommendationMarks', (texts) => {
        let wire = null;

        return {
            gone: {},
            last: null,
            failure: null,
            chain: Promise.resolve(),
            outstanding: 0,
            decisions: 0,
            timer: null,
            stopListening: null,

            init() {
                wire = this.$wire;
                this.stopListening = Livewire.hook('morphed', ({ component }) => {
                    if (component.id === wire.$id) {
                        this.gone = { ...this.gone };
                    }
                });
            },
            destroy() {
                clearTimeout(this.timer);
                this.stopListening?.();
            },

            mark(button, shelf) {
                const { ref, title } = button.closest('[data-mark]').dataset;
                this.decide({ ref, title, shelf, id: null }, () => wire.add(ref, shelf));
            },
            skip(button) {
                const { ref, title } = button.closest('[data-mark]').dataset;
                this.decide({ ref, title, shelf: null, id: null }, () => wire.dismiss(ref));
            },
            decide(decision, call) {
                const number = ++this.decisions;
                this.failure = null;
                this.gone[decision.ref] = true;
                this.last = { ...decision, number };
                this.send(call).then(
                    (result) => this.settle(decision.ref, number, result ?? {}),
                    () => this.settle(decision.ref, number, { error: texts.failed }),
                );
            },
            settle(ref, number, result) {
                const isLast = this.last?.number === number;
                if (result.error) {
                    delete this.gone[ref];
                    this.failure = result.error;
                    this.last = isLast ? null : this.last;
                } else if (isLast) {
                    this.last.id = result.id ?? null;
                }
            },
            undo() {
                const { ref } = this.last;
                this.last = null;
                this.decisions++;
                delete this.gone[ref];
                this.send(() => wire.undo(ref)).then(null, () => { this.failure = texts.failed; });
            },

            send(call) {
                clearTimeout(this.timer);
                this.outstanding++;
                const sent = this.chain.then(call);
                this.chain = sent.catch(() => null).then(() => {
                    this.outstanding--;
                    this.rest();
                });

                return sent;
            },
            rest() {
                clearTimeout(this.timer);
                if (this.outstanding === 0) {
                    this.timer = setTimeout(() => this.reload(), IDLE);
                }
            },
            reload() {
                clearTimeout(this.timer);
                if (this.outstanding > 0) {
                    return;
                }
                const seen = this.decisions;
                this.outstanding++;
                this.chain = this.chain.then(() => wire.$refresh()).catch(() => null).then(() => {
                    this.outstanding--;
                    if (seen === this.decisions) {
                        this.gone = {};
                    } else {
                        this.rest();
                    }
                });
            },

            left(section, count) {
                const cards = this.$root.querySelectorAll(`[data-section="${section}"] [data-rec]`);

                return count - Array.from(cards).filter((card) => this.gone[card.dataset.rec]).length;
            },
            message(decision) {
                return decision.shelf === null
                    ? texts.dismissed.replace(':title', decision.title)
                    : texts.added.replace(':title', decision.title).replace(':shelf', texts.shelves[decision.shelf]);
            },
        };
    });
</script>
@endscript
