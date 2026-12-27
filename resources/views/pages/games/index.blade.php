<?php

use App\Dashboard\Dashboard;
use App\Dashboard\Game\Badge;
use App\Dashboard\Game\Completion;
use App\Dashboard\Game\Priority;
use App\Dashboard\Game\Status;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Library\BulkField;
use App\Dashboard\Library\LibraryLabels;
use App\Dashboard\Library\LibraryRows;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Games library. The whole list is sent once and the browser does the searching, the tabs, the
 * filters and both views (see the script at the bottom); the server only saves changes and hands
 * back the fresh list. A click on a game opens its details in the drawer (its own component).
 */
new #[Layout('layouts::app')] class extends Component {
    public function render()
    {
        return $this->view()->title(__('Games'));
    }

    /**
     * Everything the browser needs to run the screen.
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function config(): array
    {
        $statuses = [];
        foreach (Status::cases() as $status) {
            $statuses[$status->value] = [
                'label' => LibraryLabels::status($status),
                'owned' => $status->isOwned(),
                'priority' => $status->hasPriority(),
                'queued' => $status->isQueued(),
            ];
        }

        return [
            'token' => Str::random(12),
            'rows' => $this->rows(),
            'order' => Dashboard::settings()->statusOrder(),
            'statuses' => $statuses,
            'priorities' => LibraryLabels::priorities(),
            'completions' => LibraryLabels::completions(),
            'badges' => LibraryLabels::badges(),
            'ids' => [
                'toPlay' => Status::ToPlay->value,
                'toCheck' => Status::ToCheck->value,
                'toBuy' => Status::ToBuy->value,
                'finished' => Status::Finished->value,
                'radar' => Priority::OnRadar->value,
                'normal' => Priority::Normal->value,
                'goldBadge' => Badge::Gold->value,
                'gold' => Completion::Gold->value,
                'silver' => Completion::Silver->value,
                'bronze' => Completion::Bronze->value,
            ],
            'fields' => [
                'status' => BulkField::Status->value,
                'priority' => BulkField::Priority->value,
                'coop' => BulkField::CoopTogether->value,
                'weak' => BulkField::WeakHardware->value,
            ],
            'year' => (string) now()->year,
            'locale' => str_replace('_', '-', app()->getLocale()),
            'showUrl' => Str::beforeLast(route('games.show', 0), '0'),
            'imageUrl' => Str::beforeLast(route('games.image', '_'), '_'),
            'labels' => [
                'games' => __(':count game|:count games'),
                'released' => __('Released'),
                'announced' => __('Announced'),
                'all' => __('All'),
                'radarAndNormal' => __('On radar and normal'),
                'noWaitingSequels' => __('Without waiting sequels'),
                'deal' => __('Deal'),
                'coop' => __('For two'),
                'weak' => __('Weak hardware'),
                'yes' => __('yes'),
                'no' => __('no'),
                'spent' => __('spent :amount'),
                'includingOwned' => __('including :count owned'),
                'includingYear' => __('including :count in :year'),
                'medals' => __(':gold gold · :silver silver · :bronze bronze'),
                'pricedGames' => __('from :count games with a purchase price (with DLC)'),
                'bulkFailed' => __('Could not change :failed of :total games'),
                'saveFailed' => __('Could not save the changes. Try again.'),
                'first' => __('First: :title'),
                'selected' => __(':count selected'),
                'selectVisible' => __('Select visible (:count)'),
                'deselectVisible' => __('Deselect visible'),
                'selecting' => __('Selecting'),
                'selectSeveral' => __('Select several'),
            ],
        ];
    }

    /**
     * The current list and tab order, for a page the browser brought back from its history.
     *
     * @return array{rows: list<array<string, mixed>>, order: list<string>}
     */
    public function fresh(): array
    {
        $this->skipRender();

        return ['rows' => $this->rows(), 'order' => Dashboard::settings()->statusOrder()];
    }

    /**
     * Sets one field on every selected game. A game that cannot take the change is counted and skipped.
     *
     * @param  list<int>  $ids
     * @return array{failed: int, rows: list<array<string, mixed>>}
     */
    public function bulkUpdate(array $ids, string $field, mixed $value): array
    {
        $this->skipRender();
        $bulkField = BulkField::tryFrom($field);
        $ids = array_values(array_unique(array_map(intval(...), array_filter($ids, is_scalar(...)))));
        $failed = $bulkField === null ? count($ids) : 0;

        if ($bulkField !== null) {
            $games = Dashboard::games();
            $patch = [$bulkField->value => $bulkField->isFlag() ? (bool) $value : $value];
            foreach ($ids as $id) {
                try {
                    $failed += $games->update($id, $patch) ? 0 : 1;
                } catch (ValidationError) {
                    $failed++;
                }
            }
        }

        return ['failed' => $failed, 'rows' => $this->rows()];
    }

    /**
     * @param  list<string>  $order
     * @return array{order: list<string>, error: string|null}
     */
    public function saveStatusOrder(array $order): array
    {
        $this->skipRender();
        $settings = Dashboard::settings();
        $error = null;
        try {
            $settings->setStatusOrder(array_values(array_filter($order, is_string(...))));
        } catch (ValidationError $e) {
            $error = $e->getMessage();
        }

        return ['order' => $settings->statusOrder(), 'error' => $error];
    }

    /**
     * @return array{order: list<string>, error: string|null}
     */
    public function resetStatusOrder(): array
    {
        $this->skipRender();
        $settings = Dashboard::settings();
        $settings->resetStatusOrder();

        return ['order' => $settings->statusOrder(), 'error' => null];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return (new LibraryRows(Dashboard::games()))->all(Dashboard::today());
    }
}; ?>

<section class="w-full">
    <div
        x-data="gamesLibrary"
        x-on:pageshow.window="$event.persisted && reload()"
        x-on:games-changed.window="reload()"
        class="flex flex-col gap-3 lg:gap-5"
        x-bind:class="picking && 'pb-72 lg:pb-40'">
        <script type="application/json" id="games-library-config">{!! json_encode($this->config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR) !!}</script>

        <header class="flex flex-wrap items-center gap-x-3 gap-y-3">
            <h1 data-large-title class="font-fraunces text-[28px] lg:text-[32px] font-semibold leading-none tracking-[-0.01em] text-ink lg:mr-2">{{ __('Games') }}</h1>
            <div class="order-3 w-full lg:order-none lg:w-auto lg:flex-1 lg:max-w-[360px]">
                <x-ui.search-input id="games-search" x-model="query" autocomplete="off" :placeholder="__('Search for a game…')" :label="__('Search for a game…')" />
            </div>
            <span class="flex-1"></span>
            <div class="order-4 flex w-full items-center gap-2 lg:order-none lg:w-auto">
                <div role="group" aria-label="{{ __('View') }}" class="flex flex-1 gap-1 rounded-[14px] bg-sand p-1 lg:flex-none">
                    <button type="button" x-on:click="view = 'grid'" x-bind:aria-pressed="view === 'grid'" class="h-9 flex-1 rounded-[10px] px-3.5 text-[14px] font-medium whitespace-nowrap transition-colors" x-bind:class="view === 'grid' ? 'bg-surface text-ink font-semibold shadow-[0_1px_2px_rgba(31,27,22,0.12)]' : 'text-ink-soft'">{{ __('Grid') }}</button>
                    <button type="button" x-on:click="view = 'list'" x-bind:aria-pressed="view === 'list'" class="h-9 flex-1 rounded-[10px] px-3.5 text-[14px] font-medium whitespace-nowrap transition-colors" x-bind:class="view === 'list' ? 'bg-surface text-ink font-semibold shadow-[0_1px_2px_rgba(31,27,22,0.12)]' : 'text-ink-soft'"><span class="lg:hidden">{{ __('List') }}</span><span class="hidden lg:inline">{{ __('List with summary') }}</span></button>
                </div>
                <button type="button" x-on:click="togglePicking()" x-bind:aria-pressed="picking" class="inline-flex h-11 shrink-0 items-center gap-1.5 rounded-[14px] border px-3.5 text-[14px] font-medium whitespace-nowrap transition-colors" x-bind:class="picking ? 'bg-ink border-ink text-surface' : 'border-field bg-surface text-ink'">
                    <x-icon.check class="size-4" x-show="picking" style="display: none" />
                    <span x-text="picking ? t.selecting : t.selectSeveral">{{ __('Select several') }}</span>
                </button>
            </div>
            <a href="{{ route('games.create') }}" wire:navigate aria-label="{{ __('Add game') }}" class="order-2 inline-flex size-11 shrink-0 items-center justify-center gap-2 rounded-full bg-terracotta text-[15px] font-semibold text-white transition-colors hover:bg-terracotta-dark lg:order-none lg:w-auto lg:rounded-[14px] lg:px-5">
                <x-icon.plus class="size-5" />
                <span class="hidden lg:inline">{{ __('Add game') }}</span>
            </a>
        </header>

        <x-games.library.tabs />

        <p x-show="error" x-text="error" role="alert" style="display: none" class="rounded-[14px] bg-today px-3.5 py-2.5 text-[14px] font-medium text-today-ink"></p>

        <template x-if="rows.length === 0">
            <x-ui.card class="px-5 py-8 text-center">
                <p class="font-fraunces text-[20px] font-semibold text-ink">{{ __('The library is empty') }}</p>
                <p class="mt-1 text-[14px] text-muted">{{ __('Add your first game with the “Add game” button.') }}</p>
            </x-ui.card>
        </template>
        <template x-if="rows.length > 0 && shown.length === 0">
            <x-ui.card class="px-5 py-8 text-center">
                <p class="font-fraunces text-[20px] font-semibold text-ink">{{ __('No games in this view') }}</p>
                <p class="mt-1 text-[14px] text-muted">{{ __('Change the tab, the filters or the search.') }}</p>
            </x-ui.card>
        </template>

        <template x-if="shown.length > 0 && view === 'grid'">
            <div class="flex flex-col gap-6">
                <template x-for="group in gridGroups" x-bind:key="group.key">
                    <section class="flex flex-col gap-3">
                        <template x-if="group.label">
                            <h2 class="font-fraunces text-[20px] font-semibold text-ink"><span x-text="group.label"></span> <span class="font-inter text-[14px] font-normal text-muted" x-text="group.list.length"></span></h2>
                        </template>
                        <div class="grid grid-cols-2 gap-x-3 gap-y-4 sm:grid-cols-3 lg:grid-cols-4 lg:gap-x-4 lg:gap-y-7 xl:grid-cols-5">
                            <template x-for="g in group.list" x-bind:key="g.id">
                                <x-games.library.tile />
                            </template>
                        </div>
                    </section>
                </template>
            </div>
        </template>

        <template x-if="shown.length > 0 && view === 'list'">
            <x-games.library.list />
        </template>

        <template x-if="picking">
            <x-games.library.bulk-bar />
        </template>

        <template x-if="orderOpen">
            <x-games.library.order-sheet />
        </template>
    </div>

    <livewire:games.library.drawer />

    @script
    <script>
        const FILTERS = ['oko', 'dwoje', 'slaby', 'kont'];
        const SEQUELS = 'kont';
        const ALL = 'all';
        const seenTokens = window.shamaGamesTokens ??= new Set();

        const normalize = (text) => text.toLocaleLowerCase('pl').normalize('NFD').replace(/\p{M}/gu, '').replace(/ł/g, 'l');

        Alpine.data('gamesLibrary', () => {
            const config = JSON.parse(document.getElementById('games-library-config').textContent);

            return {
            rows: [],
            order: config.order,
            statuses: config.statuses,
            priorities: config.priorities,
            completions: config.completions,
            badges: config.badges,
            ids: config.ids,
            fields: config.fields,
            t: config.labels,
            tab: config.ids.toPlay,
            only: null,
            sequels: null,
            view: 'grid',
            query: '',
            picking: false,
            picked: [],
            busy: false,
            note: '',
            error: '',
            orderOpen: false,
            orderDraft: [],
            statusTone: {
                do_ogrania: 'bg-today text-today-ink',
                do_kupienia: 'bg-gold-light text-gold-dark',
                do_sprawdzenia: 'bg-sand text-ink-soft',
                bez_konca: 'bg-sage-light text-forest',
                ukonczone: 'bg-sage-light text-forest',
                odpuszczone: 'bg-sand text-ink-soft',
                nie_warto: 'bg-sand text-ink-soft',
            },
            statusDot: {
                do_ogrania: 'bg-terracotta',
                do_kupienia: 'bg-gold',
                do_sprawdzenia: 'bg-today-border',
                bez_konca: 'bg-sage',
                ukonczone: 'bg-forest',
                odpuszczone: 'bg-faint',
                nie_warto: 'bg-field',
            },
            completionTone: {
                zloty: 'bg-gold-light text-gold-dark',
                srebrny: 'bg-sand text-ink-soft',
                brazowy: 'bg-today text-today-ink',
            },

            init() {
                const params = new URLSearchParams(window.location.search);
                const status = params.get('status');
                this.setRows(config.rows);
                this.tab = status === ALL || this.statuses[status] ? status : this.ids.toPlay;
                this.only = params.get('tylko');
                this.sequels = params.get('kontynuacje');
                this.view = params.get('widok') === 'lista' ? 'list' : 'grid';
                this.query = params.get('q') ?? '';
                ['tab', 'only', 'sequels', 'view', 'query'].forEach((key) => this.$watch(key, () => this.syncUrl()));

                if (seenTokens.has(config.token)) {
                    this.reload();
                }
                seenTokens.add(config.token);
            },

            setRows(rows) {
                rows.forEach((game) => { game.norm = normalize(game.title); });
                this.rows = rows;
            },

            async reload() {
                const fresh = await this.$wire.fresh();
                this.setRows(fresh.rows);
                this.order = fresh.order;
            },

            syncUrl() {
                const params = new URLSearchParams(window.location.search);
                const put = (key, value) => (value ? params.set(key, value) : params.delete(key));
                put('status', this.tab === this.ids.toPlay ? null : this.tab);
                put('tylko', this.only);
                put('kontynuacje', this.sequels);
                put('widok', this.view === 'list' ? 'lista' : null);
                put('q', this.query.trim());
                const search = params.toString();
                window.history.replaceState(window.history.state, '', window.location.pathname + (search ? '?' + search : ''));
            },

            get tabs() {
                const at = this.order.indexOf(this.ids.finished) + 1;

                return [...this.order.slice(0, at), ALL, ...this.order.slice(at)];
            },
            get filters() {
                return [
                    { id: 'oko', label: this.t.radarAndNormal },
                    { id: 'dwoje', label: this.t.coop },
                    { id: 'slaby', label: this.t.weak },
                    { id: SEQUELS, label: this.t.noWaitingSequels },
                ];
            },
            get tabDefaults() {
                return [this.ids.toPlay, this.ids.toBuy].includes(this.tab) ? 'oko' : '';
            },
            get defaultHide() {
                return this.tab !== ALL && this.statuses[this.tab].queued;
            },
            get active() {
                const chosen = (this.only ?? this.tabDefaults).split(',').filter((id) => id !== SEQUELS && FILTERS.includes(id));
                const hide = this.sequels === null ? this.defaultHide : this.sequels === 'ukryj';

                return hide ? [...chosen, SEQUELS] : chosen;
            },
            get searched() {
                const needle = normalize(this.query.trim());

                return needle ? this.rows.filter((game) => game.norm.includes(needle)) : this.rows;
            },
            get inTab() {
                return this.tab === ALL ? this.searched : this.searched.filter((game) => game.status === this.tab);
            },
            get shown() {
                const active = this.active;
                const list = this.inTab.filter((game) => this.pass(game, active));

                return this.tab === ALL ? list : this.dealsFirst(list);
            },
            dealsFirst(list) {
                return [...list.filter((game) => game.deal), ...list.filter((game) => ! game.deal)];
            },
            get gridGroups() {
                if (this.tab !== this.ids.toCheck) {
                    return [{ key: 'all', label: '', list: this.shown }];
                }
                const soon = this.shown.filter((game) => game.unreleased)
                    .sort((a, b) => (a.releaseEnd ?? '').localeCompare(b.releaseEnd ?? ''));

                return [
                    { key: 'released', label: this.t.released, list: this.shown.filter((game) => ! game.unreleased) },
                    { key: 'announced', label: this.t.announced, list: soon },
                ].filter((group) => group.list.length > 0);
            },
            get listGroups() {
                const sum = (list, key) => list.reduce((total, game) => total + (game[key] ?? 0), 0);

                return this.order
                    .map((id) => ({ id, list: this.dealsFirst(this.shown.filter((game) => game.status === id)) }))
                    .filter((group) => group.list.length > 0)
                    .map((group) => {
                        const hours = sum(group.list, 'hours');
                        const spent = sum(group.list, 'spent');

                        return {
                            ...group,
                            share: 100 * group.list.length / this.shown.length,
                            info: [
                                this.count(group.list.length),
                                hours ? this.hours(hours) : null,
                                spent ? this.t.spent.replace(':amount', this.money(spent)) : null,
                            ].filter(Boolean).join(' · '),
                        };
                    });
            },
            get stats() {
                const games = this.shown;
                const done = games.filter((game) => game.status === this.ids.finished);
                const medal = (id) => done.filter((game) => game.completion === id).length;

                return {
                    total: games.length,
                    owned: this.t.includingOwned.replace(':count', games.filter((game) => this.statuses[game.status].owned).length),
                    done: done.length,
                    doneYear: this.t.includingYear
                        .replace(':count', done.filter((game) => game.finishedYear === config.year).length)
                        .replace(':year', config.year),
                    medals: done.filter((game) => game.completion).length,
                    medalsSplit: this.t.medals.replace(':gold', medal(this.ids.gold))
                        .replace(':silver', medal(this.ids.silver)).replace(':bronze', medal(this.ids.bronze)),
                    hours: this.hours(games.reduce((total, game) => total + (game.hours ?? 0), 0)),
                    spent: this.money(games.reduce((total, game) => total + (game.spent ?? 0), 0)),
                    priced: this.t.pricedGames.replace(':count', games.filter((game) => game.priced).length),
                };
            },
            get chosen() {
                return this.rows.filter((game) => this.picked.includes(game.id));
            },
            get chosenWithPriority() {
                return this.chosen.filter((game) => this.statuses[game.status].priority).length;
            },
            get allVisiblePicked() {
                return this.shown.length > 0 && this.shown.every((game) => this.picked.includes(game.id));
            },

            test(id, game) {
                switch (id) {
                    case 'oko': return game.priority === this.ids.radar || game.priority === this.ids.normal;
                    case 'dwoje': return !! game.coop;
                    case 'slaby': return !! game.weak;
                    default: return ! game.waits;
                }
            },
            pass(game, active, skip = null) {
                return active.every((id) => id === skip || this.test(id, game));
            },
            tabCount(id) {
                return id === ALL ? this.searched.length : this.searched.filter((game) => game.status === id).length;
            },
            filterCount(id) {
                return this.inTab.filter((game) => this.test(id, game)).length;
            },
            tabLabel(id) {
                return id === ALL ? this.t.all : this.statuses[id].label;
            },
            setTab(id) {
                this.only = null;
                this.sequels = null;
                this.tab = id;
            },
            toggleFilter(id) {
                if (id === SEQUELS) {
                    const hide = ! this.active.includes(SEQUELS);
                    this.sequels = hide === this.defaultHide ? null : (hide ? 'ukryj' : 'pokaz');

                    return;
                }
                const next = this.active.filter((item) => item !== SEQUELS);
                const value = FILTERS.filter((item) => (item === id ? ! next.includes(item) : next.includes(item))).join(',');
                this.only = value === this.tabDefaults ? null : (value || 'brak');
            },

            showUrl(id) {
                return config.showUrl + id;
            },
            imageUrl(name) {
                return config.imageUrl + encodeURIComponent(name);
            },
            open(game, event) {
                if (this.picking) {
                    event.preventDefault();
                    this.togglePick(game.id);

                    return;
                }
                if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                    return;
                }
                event.preventDefault();
                this.$dispatch('game-drawer-open', {
                    id: game.id,
                    title: game.title,
                    cover: game.cover ? this.imageUrl(game.cover) : null,
                });
            },
            isPicked(id) {
                return this.picked.includes(id);
            },
            togglePick(id) {
                this.picked = this.isPicked(id) ? this.picked.filter((item) => item !== id) : [...this.picked, id];
            },
            togglePicking() {
                this.picking = ! this.picking;
                this.picked = [];
                this.note = '';
            },
            toggleVisible() {
                this.picked = this.allVisiblePicked
                    ? []
                    : [...new Set([...this.picked, ...this.shown.map((game) => game.id)])];
            },
            async apply(field, value, label) {
                const ids = this.chosen.map((game) => game.id);
                if (! ids.length || this.busy) {
                    return;
                }
                this.busy = true;
                this.note = '';
                this.error = '';
                try {
                    const result = await this.$wire.bulkUpdate(ids, field, value);
                    this.setRows(result.rows);
                    if (result.failed) {
                        this.error = this.t.bulkFailed.replace(':failed', result.failed).replace(':total', ids.length);
                    }
                    this.note = label + ': ' + this.count(ids.length - result.failed);
                } catch (e) {
                    this.error = this.t.saveFailed;
                } finally {
                    this.busy = false;
                }
            },
            applyFlag(field, label, value) {
                this.apply(field, value, label + ': ' + (value ? this.t.yes : this.t.no));
            },

            openOrder() {
                this.orderDraft = [...this.order];
                this.orderOpen = true;
            },
            moveStatus(index, step) {
                const to = index + step;
                if (to < 0 || to >= this.orderDraft.length) {
                    return;
                }
                const draft = [...this.orderDraft];
                [draft[index], draft[to]] = [draft[to], draft[index]];
                this.orderDraft = draft;
            },
            async storeOrder(reset) {
                this.error = '';
                try {
                    const result = reset
                        ? await this.$wire.resetStatusOrder()
                        : await this.$wire.saveStatusOrder(this.orderDraft);
                    this.order = result.order;
                    this.error = result.error ?? '';
                } catch (e) {
                    this.error = this.t.saveFailed;
                }
                this.orderOpen = false;
            },

            plural(count, forms) {
                const list = forms.split('|');
                const ones = count % 10;
                const tens = count % 100;
                let form = count === 1 ? 0 : 1;
                if (list.length > 2 && count !== 1) {
                    form = ones >= 2 && ones <= 4 && (tens < 12 || tens > 14) ? 1 : 2;
                }

                return (list[form] ?? list[list.length - 1]).replace(':count', count);
            },
            count(count) {
                return this.plural(count, this.t.games);
            },
            money(value) {
                return value.toLocaleString(config.locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' zł';
            },
            hours(value) {
                return value.toLocaleString(config.locale, { maximumFractionDigits: 1 }) + ' h';
            },
            markers(game) {
                return [game.coop && this.t.coop, game.weak && this.t.weak].filter(Boolean).join(', ');
            },
            completionLabel(game) {
                return game.status === this.ids.finished && game.completion ? this.completions[game.completion] : '';
            },
            badgeLabel(game) {
                return game.badge ? '★ ' + this.badges[game.badge] : '';
            },
            priorityLabel(game) {
                return game.priority ? this.priorities[game.priority] : '';
            },
            rowSummary(game) {
                return [this.markers(game), this.completionLabel(game), this.badgeLabel(game), this.priorityLabel(game)]
                    .filter(Boolean).join(' · ');
            },
            };
        });
    </script>
    @endscript
</section>
