<?php

use App\Dashboard\Card\CardFacts;
use App\Dashboard\Card\CardFormat;
use App\Dashboard\Card\CardLabels;
use App\Dashboard\Dashboard;
use App\Dashboard\Game\Badge;
use App\Dashboard\Game\Status;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Screens\RecommendedGame;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Details of one game, sliding in over the library. The browser opens the shell at once and asks
 * for the game with show(); only that game is read and rendered. The quick choices save at once
 * and tell the library to fetch its list again.
 */
new class extends Component {
    public const EVENT_CHANGED = 'games-changed';

    #[Locked]
    public ?int $gameId = null;

    public ?string $error = null;

    /** @return array<string, mixed>|null */
    #[Computed]
    public function game(): ?array
    {
        return $this->gameId === null ? null : Dashboard::games()->get($this->gameId);
    }

    public function show(int $id): void
    {
        $this->error = null;
        $this->gameId = $id;
        RecommendedGame::complete($id);
        unset($this->game);
    }

    public function setStatus(string $status): void
    {
        $this->patch(['status' => $status]);
    }

    public function setPriority(string $priority): void
    {
        $this->patch(['priority' => $priority]);
    }

    public function toggleTag(string $tag): void
    {
        if ($this->game !== null && array_key_exists($tag, CardLabels::tags())) {
            $this->patch([$tag => ! $this->game[$tag]]);
        }
    }

    public function setCompletion(string $completion): void
    {
        $this->patch(['completion' => $completion]);
    }

    public function setBadge(string $badge): void
    {
        $this->patch(['badge' => $badge === '' ? null : $badge]);
    }

    /**
     * Picking the status a DLC already has clears it, as on the game card.
     */
    public function setDlcStatus(int $dlcId, string $status): void
    {
        foreach ($this->game['dlcs'] ?? [] as $dlc) {
            if ($dlc['id'] === $dlcId) {
                $next = $dlc['status'] === $status ? null : $status;
                $this->attempt(fn () => Dashboard::dlcs()->update($dlcId, ['status' => $next]));
            }
        }
    }

    /** @param array<string, mixed> $patch */
    private function patch(array $patch): void
    {
        if ($this->gameId !== null) {
            $this->attempt(fn () => Dashboard::games()->update($this->gameId, $patch));
        }
    }

    /**
     * Runs a change; a refused value becomes a message in the drawer, a saved one refreshes the library.
     */
    private function attempt(Closure $action): void
    {
        $this->error = null;
        try {
            $action();
            $this->dispatch(self::EVENT_CHANGED);
        } catch (ValidationError $e) {
            $this->error = $e->getMessage();
        } finally {
            unset($this->game);
        }
    }
};
?>

@php
    $game = $this->game;
    $cardUrl = Str::beforeLast(route('games.show', 0), '0');
    $skeleton = 'animate-pulse rounded-[10px] bg-sand';
@endphp

<div
    x-data="gameDrawer(@js($cardUrl))"
    x-on:game-drawer-open.window="show($event.detail)"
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
        aria-label="{{ __('Game details') }}"
        class="fixed inset-x-0 bottom-0 z-50 flex h-[94dvh] flex-col overscroll-contain rounded-t-[24px] bg-cream shadow-[0_-12px_40px_rgba(31,27,22,0.22)] lg:inset-y-0 lg:left-auto lg:right-0 lg:h-auto lg:w-[480px] lg:rounded-none lg:border-l lg:border-line lg:shadow-[-24px_0_60px_rgba(31,27,22,0.22)]">
        <div class="mt-2 h-1 w-9 shrink-0 self-center rounded bg-field lg:hidden"></div>
        <div class="flex shrink-0 items-center gap-2 px-4 pt-1 lg:px-5 lg:pt-3">
            <h2 autofocus tabindex="-1" class="min-w-0 flex-1 truncate font-fraunces text-[20px] font-semibold text-ink outline-none">{{ __('Game details') }}</h2>
            <a x-bind:href="cardUrl" wire:navigate class="hidden min-h-11 items-center gap-1 px-2 text-[14px] font-semibold text-terracotta lg:inline-flex">
                {{ __('Full page') }} <x-icon.arrow-up-right class="size-4" />
            </a>
            <button type="button" x-on:click="close()" aria-label="{{ __('Close') }}" class="-mr-2.5 flex size-11 shrink-0 items-center justify-center text-ink">
                <x-icon.x class="size-[18px]" />
            </button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pb-6 pt-2 lg:px-5">
            <div x-show="loading" aria-hidden="true" class="space-y-4">
                <div class="flex gap-4">
                    <span class="relative block aspect-[3/4] w-[104px] shrink-0 overflow-hidden rounded-[14px] bg-sand">
                        <template x-if="preview.cover">
                            <img x-bind:src="preview.cover" alt="" class="absolute inset-0 size-full object-cover">
                        </template>
                    </span>
                    <div class="min-w-0 flex-1 space-y-2.5">
                        <p x-show="preview.title" x-text="preview.title" class="font-fraunces text-[24px] font-semibold leading-[1.15] tracking-[-0.01em] text-ink"></p>
                        <div x-show="! preview.title" class="{{ $skeleton }} h-7 w-4/5"></div>
                        <div class="{{ $skeleton }} h-4 w-3/5"></div>
                        <div class="{{ $skeleton }} h-6 w-24 rounded-full!"></div>
                    </div>
                </div>
                <div class="{{ $skeleton }} h-44 rounded-[20px]!"></div>
                <div class="{{ $skeleton }} h-28 rounded-[20px]!"></div>
                <div class="{{ $skeleton }} h-40 rounded-[20px]!"></div>
            </div>

            <div x-show="! loading" wire:key="drawer-game-{{ $gameId ?? 'none' }}">
                @if ($game !== null)
                @php
                    $status = Status::from($game['status']);
                    $today = Dashboard::today();
                    $meta = array_filter([$game['developer'], CardFormat::year($game['releaseDate']), $game['country']]);
                    $visibleDlcs = array_values(array_filter($game['dlcs'], fn (array $dlc) => ! $dlc['hidden']));
                    $hasSteam = $game['steamScore'] !== null;
                @endphp
                <div class="space-y-4">
                    <div class="flex gap-4">
                        <x-games.cover :image="$game['coverUrl'] ? basename($game['coverUrl']) : null" title="" class="w-[104px] shrink-0 self-start {{ $game['badge'] === Badge::Gold->value ? 'ring-2 ring-gold' : '' }}" />
                        <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                            <h3 class="font-fraunces text-[24px] font-semibold leading-[1.15] tracking-[-0.01em] text-ink">{{ $game['title'] }}</h3>
                            @if ($meta)
                            <p class="text-[13px] text-muted">{{ implode(' · ', $meta) }}</p>
                            @endif
                            @if ($game['badge'] || $game['completion'])
                            <div class="flex flex-wrap gap-1.5 pt-0.5">
                                @if ($game['badge'])
                                <x-ui.badge :tone="$game['badge'] === Badge::Gold->value ? 'watch' : 'plain'">★ {{ CardLabels::badge($game['badge']) }}</x-ui.badge>
                                @endif
                                @if ($game['completion'])
                                <x-ui.badge tone="done"><x-icon.trophy class="-ml-0.5 mr-1 size-3.5" />{{ CardLabels::completion($game['completion']) }}</x-ui.badge>
                                @endif
                            </div>
                            @endif
                            <x-games.card.missing-link :missing="CardFacts::missing($game, $today)" class="text-[13px]! leading-snug" />
                        </div>
                    </div>

                    <x-games.card.review-links :reviews="CardFacts::reviewLinks($game, $today)" class="text-[14px]" />

                    @if ($game['genres'] !== [])
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($game['genres'] as $genre)
                        <span class="inline-flex h-7 items-center rounded-full bg-sand px-2.5 text-[13px] font-medium text-ink-soft">{{ $genre }}</span>
                        @endforeach
                    </div>
                    @endif

                    <x-games.card.error :message="$error" />

                    <x-games.card.section :title="__('Status')">
                        <x-games.card.status-picker :status="$status" />
                        @if ($status->hasPriority())
                        <div class="space-y-2 border-t border-divider pt-3">
                            <x-ui.section-label>{{ __('Priority') }}</x-ui.section-label>
                            <x-games.card.priority-picker :priority="$game['priority']" />
                        </div>
                        @endif
                        <div class="space-y-2 border-t border-divider pt-3">
                            <x-ui.section-label>{{ __('Tags') }}</x-ui.section-label>
                            <x-games.card.tags :game="$game" />
                        </div>
                    </x-games.card.section>

                    @if ($visibleDlcs !== [])
                    <x-games.card.section title="DLC" :hint="CardFacts::dlcSummary($game)" class="overflow-hidden">
                        <div class="-mx-4 -mb-4">
                            @foreach ($visibleDlcs as $dlc)
                            <div wire:key="drawer-dlc-{{ $dlc['id'] }}" class="space-y-2 border-t border-divider px-4 py-3">
                                <div class="text-[15px] font-semibold leading-snug text-ink">{{ $dlc['title'] }}</div>
                                <x-games.card.dlc-status :dlc="$dlc" />
                            </div>
                            @endforeach
                        </div>
                    </x-games.card.section>
                    @endif

                    @if ($status->isOwned())
                    <x-games.card.section :title="__('Distinctions')">
                        @if ($status === Status::Finished)
                        <div class="space-y-2">
                            <x-ui.section-label>{{ __('My set') }}</x-ui.section-label>
                            <x-games.card.completion-picker :game="$game" columns="" />
                        </div>
                        @endif
                        <div @class(['space-y-2', 'border-t border-divider pt-3' => $status === Status::Finished])>
                            <x-ui.section-label>{{ __('Game badge') }}</x-ui.section-label>
                            <x-games.card.badge-picker :badge="$game['badge']" />
                            @if ($game['badge'] && $game['badgeNote'])
                            <p class="border-l-2 border-gold pl-3 text-[14px] italic text-ink-soft">„{{ $game['badgeNote'] }}”</p>
                            @endif
                        </div>
                    </x-games.card.section>
                    @endif

                    <section aria-label="{{ __('Ratings') }}" class="grid grid-cols-2 gap-3">
                        <x-ui.stat :label="__('Critics')" :value="$game['criticScore'] ?? '—'" :hint="$game['criticScore'] === null ? __('no data') : __('reviewers’ average')" class="lg:px-3.5! lg:py-3!" />
                        <x-ui.stat label="Steam" :value="$hasSteam ? $game['steamScore'] . '%' : '—'" :hint="$game['steamLabel'] ?? ($hasSteam ? null : __('no data'))" class="lg:px-3.5! lg:py-3!" />
                    </section>

                    <x-games.card.section :title="__('Playthrough time')" :hint="__('from the game database')">
                        <x-games.card.times :rows="CardFacts::times($game)" />
                    </x-games.card.section>

                    <x-games.card.section :title="__('Game data')">
                        <x-games.card.facts :items="CardFacts::gameFacts($game)" />
                    </x-games.card.section>

                    @if ($status->isOwned())
                    <x-games.card.section :title="__('My history')">
                        <x-games.card.facts :items="CardFacts::historyFacts($game)" />
                    </x-games.card.section>
                    @endif

                    @if ($game['note'])
                    <x-games.card.section :title="__('Note')">
                        <p class="whitespace-pre-line text-[14px] text-ink-soft">{{ $game['note'] }}</p>
                    </x-games.card.section>
                    @endif
                </div>
                @elseif ($gameId !== null)
                <x-ui.card class="px-5 py-8 text-center">
                    <p class="font-fraunces text-[20px] font-semibold text-ink">{{ __('This game is no longer in the library.') }}</p>
                </x-ui.card>
                @endif
            </div>
        </div>

        <div class="flex shrink-0 gap-2 border-t border-line bg-surface px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] lg:hidden">
            <button type="button" x-on:click="close()" class="h-12 flex-1 rounded-[14px] border border-field bg-surface text-[15px] font-semibold text-ink">{{ __('Close') }}</button>
            <a x-bind:href="cardUrl" wire:navigate class="inline-flex h-12 flex-1 items-center justify-center gap-1.5 rounded-[14px] bg-terracotta text-[15px] font-semibold text-white">
                {{ __('Full page') }} <x-icon.arrow-up-right class="size-4" />
            </a>
        </div>
    </aside>
</div>

@script
<script>
    const PARAM = 'gra';
    const LOCK = 'overflow-hidden';

    Alpine.data('gameDrawer', (cardBase) => ({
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

        get cardUrl() {
            return cardBase + (this.wanted ?? '');
        },
        urlId() {
            return Number(new URLSearchParams(window.location.search).get(PARAM)) || null;
        },
        address(id) {
            const params = new URLSearchParams(window.location.search);
            id ? params.set(PARAM, id) : params.delete(PARAM);
            const search = params.toString();

            return window.location.pathname + (search ? '?' + search : '');
        },

        sync() {
            const id = this.urlId();
            id ? this.load(id, {}) : this.hide();
        },
        show(game) {
            window.history.pushState(window.history.state, '', this.address(game.id));
            this.pushed = true;
            this.load(game.id, game);
        },
        async load(id, preview) {
            this.open = true;
            document.documentElement.classList.add(LOCK);
            this.wanted = id;
            if (this.shown !== id) {
                this.preview = preview;
                this.loading = true;
            }
            await this.$wire.show(id);
            if (this.wanted === id) {
                this.shown = id;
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
            document.documentElement.classList.remove(LOCK);
        },
    }));
</script>
@endscript
