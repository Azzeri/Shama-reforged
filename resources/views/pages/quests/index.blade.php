<?php

use App\Quests\Field;
use App\Quests\QuestSource;
use App\Quests\QuestState;
use App\Quests\QuestStore;
use App\Quests\StoreError;
use App\Quests\UespClient;
use App\Quests\UespUnavailable;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Quest Journal: checklist of the quests of a Morrowind mod project. The whole
 * list is sent to the browser once and drawn there (Alpine); every action below
 * only saves and answers with what changed, the page is never re-rendered.
 */
new #[Layout('layouts::app')] class extends Component {
    private const SESSION_SOURCE = 'quests.source';

    private const ERROR = 'error';

    private const UPDATE_TIME_LIMIT = 900;

    public function render()
    {
        return $this->view()->title(__('Project Tamriel'));
    }

    /** Project shown on entry: the one opened last in this session. */
    public function source(): QuestSource
    {
        return QuestSource::tryFrom((string) session(self::SESSION_SOURCE)) ?? QuestSource::TamrielRebuilt;
    }

    /**
     * Everything the browser needs to draw a project.
     *
     * @return array<string, mixed>
     */
    public function journal(QuestSource $source): array
    {
        $state = app(QuestStore::class)->state($source);
        $pages = array_count_values(array_column($state[Field::QUESTS], Field::PAGE));
        $known = [];
        $quests = [];

        foreach ($state[Field::QUESTS] as $quest) {
            $known[$quest[Field::KEY]] = true;
            $quests[] = [
                Field::KEY => $quest[Field::KEY],
                Field::NAME => $quest[Field::NAME],
                Field::DESCRIPTION => $quest[Field::DESCRIPTION],
                Field::URL => $quest[Field::URL],
                Field::SECTION => $quest[Field::SECTION],
                Field::GROUP => $quest[Field::GROUP],
                Field::HEADER => $quest[Field::HEADER],
                Field::GIVER => $quest[Field::GIVER],
                Field::PLACE => $quest[Field::PLACE],
                Field::REV => $quest[Field::REV],
                'dup' => $pages[$quest[Field::PAGE]] > 1,
            ];
        }

        $progress = [];

        foreach ($state[QuestStore::PROGRESS] as $key => $entry) {
            $progress[$key] = isset($known[$key])
                ? [Field::STATE => $entry[Field::STATE], Field::REV => $entry[Field::REV]]
                : $entry;
        }

        return [
            QuestStore::SOURCE => $state[QuestStore::SOURCE],
            QuestStore::TITLE => $state[QuestStore::TITLE],
            Field::UPDATED_AT => $state[Field::UPDATED_AT],
            QuestStore::SUMMARY_ADDED => $state[Field::LAST_UPDATE][QuestStore::SUMMARY_ADDED] ?? null,
            Field::QUESTS => $quests,
            QuestStore::PROGRESS => (object) $progress,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[Renderless]
    public function loadJournal(string $source): array
    {
        return $this->answer($source, function (QuestSource $source) {
            session([self::SESSION_SOURCE => $source->value]);

            return $this->journal($source);
        });
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, mixed>
     */
    #[Renderless]
    public function markQuests(string $source, array $keys, string $state): array
    {
        return $this->answer($source, fn (QuestSource $source) => $this->changes(
            app(QuestStore::class)->setState($source, $this->keys($keys), $state),
        ));
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, mixed>
     */
    #[Renderless]
    public function keepSkipped(string $source, array $keys): array
    {
        return $this->answer($source, fn (QuestSource $source) => $this->changes(
            app(QuestStore::class)->acknowledge($source, $this->keys($keys)),
        ));
    }

    /**
     * Undo of the last change: puts the entries from before it back.
     *
     * @return array<string, mixed>
     */
    #[Renderless]
    public function restoreEntries(string $source, mixed $entries): array
    {
        return $this->answer($source, fn (QuestSource $source) => [
            QuestStore::CHANGED => (object) app(QuestStore::class)->restore($source, $entries),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    #[Renderless]
    public function updateFromUesp(string $source): array
    {
        set_time_limit(self::UPDATE_TIME_LIMIT);

        return $this->answer($source, fn (QuestSource $source) => [
            'summary' => app(QuestStore::class)->update($source),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    #[Renderless]
    public function importProgress(string $source, mixed $data): array
    {
        return $this->answer($source, fn (QuestSource $source) => [
            'imported' => app(QuestStore::class)->replaceProgress($source, $data),
        ]);
    }

    #[Renderless]
    public function exportProgress(string $source): ?StreamedResponse
    {
        $from = QuestSource::tryFrom($source);

        if ($from === null) {
            return null;
        }

        $progress = app(QuestStore::class)->export($from);
        $name = sprintf('%s_progress_%s.json', $from->value, substr(QuestStore::now(), 0, 10));

        return response()->streamDownload(function () use ($progress) {
            echo json_encode((object) $progress, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, $name, ['Content-Type' => 'application/json']);
    }

    /**
     * Static part of the screen for the browser: projects, the UESP address and the texts used by the script.
     *
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return [
            'sources' => array_map(
                fn (QuestSource $source) => ['id' => $source->value, QuestStore::TITLE => $source->title()],
                QuestSource::cases(),
            ),
            'uesp' => UespClient::BASE,
            'states' => [
                QuestState::Todo->value => __('to do'),
                QuestState::Done->value => __('completed'),
                QuestState::Skipped->value => __('skipped'),
            ],
            't' => [
                'todo' => __('To do'),
                'forget' => __('Forget this quest'),
                'wasIn' => __('Was in:'),
                'ofQuests' => __('of :total quests'),
                'skippedTodo' => __('Skipped: :skipped · to do: :todo'),
                'updated' => __('List from UESP updated :date'),
                'newInUpdate' => __(':count new in that update'),
                'neverUpdated' => __('List never updated from UESP (change detection starts after the first update)'),
                'noList' => __('No :title quest list yet. Download it from UESP.'),
                'update' => __('Update from UESP'),
                'updating' => __('Updating…'),
                'downloading' => __(
                    'Downloading the quest list and page revisions from UESP, this can take a minute…',
                ),
                'updatedSummary' => __('Updated: :total quests, :added new, :removed removed from the list'),
                'moved' => __(':count progress entries re-attached (page renamed or moved)'),
                'orphaned' => __(':count marked quests no longer on the list'),
                'changedCount' => __('Changed skipped quests: :count.'),
                'showChanged' => __('Show changed'),
                'updateFailed' => __('Update failed: :message'),
                'savingFailed' => __('Saving failed: :message. Reloaded the last saved state.'),
                'keepFailed' => __('Saving failed: :message'),
                'undoFailed' => __('Undo failed: :message. Reloaded the last saved state.'),
                'importFailed' => __('Import failed: :message'),
                'importConfirm' => __('Replace all :title progress with this file? A backup is made first.'),
                'loadFailed' => __('Could not load data: :message'),
                'notJson' => __('this is not a JSON file'),
                'noAnswer' => __('no answer from the server'),
                'markedOne' => __('“:name” marked as :state'),
                'markedMany' => __(':count quests marked as :state'),
                'keptOne' => __('“:name” kept skipped'),
                'keptMany' => __(':count quests kept skipped'),
                'removedSection' => __('No longer on the UESP list'),
                'removedGroup' => __('Removed quests'),
            ],
        ];
    }

    /**
     * Runs an action for a project and turns a refusal into an answer the script can show.
     *
     * @param  Closure(QuestSource): array<string, mixed>  $action
     * @return array<string, mixed>
     */
    private function answer(string $source, Closure $action): array
    {
        $from = QuestSource::tryFrom($source);

        if ($from === null) {
            return [self::ERROR => __('Unknown source :source', ['source' => $source])];
        }

        try {
            return $action($from);
        } catch (StoreError $e) {
            return [self::ERROR => $e->getMessage()];
        } catch (UespUnavailable $e) {
            return [self::ERROR => __('UESP download failed: :message', ['message' => $e->getMessage()])];
        }
    }

    /**
     * @param  array{changed: array<string, mixed>, before: array<string, mixed>}  $result
     * @return array<string, object>
     */
    private function changes(array $result): array
    {
        return [
            QuestStore::CHANGED => (object) $result[QuestStore::CHANGED],
            QuestStore::BEFORE => (object) $result[QuestStore::BEFORE],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @return list<string>
     */
    private function keys(array $keys): array
    {
        return array_values(array_map(strval(...), array_filter($keys, is_scalar(...))));
    }
}; ?>

<section class="w-full space-y-4 lg:space-y-5">
    <div x-data="questJournal(@js($this->config()))" wire:ignore x-on:keydown.window="undoKey($event)" class="space-y-4 lg:space-y-5">
        <script type="application/json" data-quest-journal>{!! json_encode($this->journal($this->source()), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>

        <x-ui.page-header :title="__('Project Tamriel')">
            <div class="hidden rounded-[14px] bg-sand p-1 gap-1 lg:flex" role="tablist">
                <template x-for="item in sources" :key="item.id">
                    <button type="button" role="tab" x-on:click="load(item.id)" :aria-selected="source === item.id ? 'true' : 'false'"
                        class="h-9 rounded-[10px] px-3.5 text-[14px] whitespace-nowrap transition-colors"
                        :class="source === item.id ? 'bg-surface text-ink font-semibold shadow-[0_1px_2px_rgba(31,27,22,0.12)]' : 'text-ink-soft font-medium'"
                        x-text="item.title"></button>
                </template>
            </div>
            <button type="button" x-on:click="runUpdate()" :disabled="updating"
                title="{{ __('Download the current quest list and page revisions from UESP') }}"
                class="hidden h-11 items-center rounded-[14px] border border-field bg-surface px-3.5 text-[14px] font-medium text-ink disabled:opacity-45 lg:flex"
                x-text="updating ? t.updating : t.update">{{ __('Update from UESP') }}</button>
            <flux:dropdown position="bottom" align="end">
                <button type="button" class="flex size-11 items-center justify-center rounded-full border border-field bg-surface text-ink lg:rounded-[14px]" aria-label="{{ __('More options') }}">
                    <x-icon.dots class="size-5" />
                </button>
                <flux:menu>
                    <flux:menu.item x-on:click="runUpdate()" class="lg:hidden">{{ __('Update from UESP') }}</flux:menu.item>
                    <flux:menu.item x-on:click="exportProgress()">{{ __('Export progress') }}</flux:menu.item>
                    <flux:menu.item x-on:click="$refs.importFile.click()">{{ __('Import progress') }}</flux:menu.item>
                    <flux:menu.separator />
                    <flux:menu.item x-on:click="setAllOpen(true)">{{ __('Expand all') }}</flux:menu.item>
                    <flux:menu.item x-on:click="setAllOpen(false)">{{ __('Collapse all') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </x-ui.page-header>
        <input type="file" x-ref="importFile" accept=".json,application/json" class="hidden" x-on:change="pickImport($event)" aria-label="{{ __('Import progress') }}">

        <div class="-mx-4 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none] lg:hidden">
            <template x-for="item in sources" :key="item.id">
                <button type="button" x-on:click="load(item.id)" :aria-pressed="source === item.id ? 'true' : 'false'"
                    class="inline-flex h-9 shrink-0 items-center rounded-full border px-3.5 text-[14px] font-medium whitespace-nowrap transition-colors"
                    :class="source === item.id ? 'bg-ink border-ink text-surface' : 'border-field bg-surface text-ink'"
                    x-text="item.title"></button>
            </template>
        </div>

        <p class="text-[13px] text-muted" x-text="meta()"></p>

        <template x-if="banner">
            <div role="status" class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-2xl border px-3.5 py-2.5 text-[14px] leading-snug"
                :class="{ 'border-today-border bg-today text-today-ink': banner.kind === 'error', 'border-gold bg-gold-light text-gold-dark': banner.kind === 'warn', 'border-line bg-surface text-ink': ! banner.kind }">
                <span class="min-w-0 flex-1 basis-56" x-text="banner.text"></span>
                <template x-for="action in banner.actions" :key="action.label">
                    <button type="button" x-on:click="action.run()" class="h-9 shrink-0 rounded-full border border-field bg-surface px-3.5 text-[14px] font-semibold text-ink" x-text="action.label"></button>
                </template>
                <button type="button" x-on:click="banner = null" aria-label="{{ __('Close') }}" class="-mr-1.5 flex size-9 shrink-0 items-center justify-center">
                    <x-icon.x class="size-4" />
                </button>
            </div>
        </template>

        <x-ui.card class="flex flex-col gap-2.5 p-3.5 lg:hidden">
            <div class="flex items-baseline justify-between gap-3">
                <span>
                    <span class="font-fraunces text-[22px] font-semibold text-ink tabular-nums" x-text="view.counts.done"></span>
                    <span class="text-[14px] text-muted" x-text="t.ofQuests.replace(':total', view.counts.all)"></span>
                </span>
                <span class="text-[14px] font-semibold text-forest tabular-nums" x-text="percent()"></span>
            </div>
            <x-quests.bar done="view.counts.done" total="view.counts.all" second="view.counts.skipped" thick />
            <span class="text-[13px] text-muted" x-text="t.skippedTodo.replace(':skipped', view.counts.skipped).replace(':todo', view.counts.todo)"></span>
        </x-ui.card>

        <div class="hidden grid-cols-4 gap-4 lg:grid">
            <x-quests.stat :label="__('Completed')" value="view.counts.done" tone="forest" />
            <x-quests.stat :label="__('To do')" value="view.counts.todo" />
            <x-quests.stat :label="__('Skipped')" value="view.counts.skipped" tone="gold" />
            <x-quests.stat :label="__('Progress')" value="percent()" />
        </div>
        <x-quests.bar done="view.counts.done" total="view.counts.all" second="view.counts.skipped" thick class="hidden lg:flex" />

        <div class="flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-center lg:gap-2">
            <div class="lg:mr-2 lg:w-[360px]">
                <x-ui.search-input x-model.debounce.150ms="term" placeholder="{{ __('Search quests, characters, places…') }}" />
            </div>
            <div class="-mx-4 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none] lg:mx-0 lg:flex-wrap lg:overflow-visible lg:px-0">
                <x-quests.filter-chip filter="todo" count="view.counts.todo">{{ __('To do') }}</x-quests.filter-chip>
                <x-quests.filter-chip filter="done" count="view.counts.done">{{ __('Completed') }}</x-quests.filter-chip>
                <x-quests.filter-chip filter="skipped" count="view.counts.skipped">{{ __('Skipped') }}</x-quests.filter-chip>
                <x-quests.filter-chip filter="all" count="view.counts.all">{{ __('All') }}</x-quests.filter-chip>
                <x-quests.filter-chip filter="changed" count="view.counts.changed" title="{{ __('Skipped quests whose UESP page changed since you skipped them') }}">{{ __('Changed') }}</x-quests.filter-chip>
                <x-quests.filter-chip filter="new" count="view.counts.new" title="{{ __('Quests added to UESP in the last update') }}">{{ __('New quests') }}</x-quests.filter-chip>
            </div>
        </div>

        <div class="space-y-4 transition-opacity lg:space-y-5" :class="updating || loading ? 'pointer-events-none opacity-50' : ''">
            <template x-for="section in view.sections" :key="section.title">
                <section>
                    <h2 class="mb-2 text-[11px] font-semibold uppercase tracking-[0.09em] text-muted" x-text="section.title"></h2>
                    <template x-if="section.orphan">
                        <p class="mb-2 text-[13px] leading-snug text-muted">{{ __('You marked these quests, but they disappeared from the list on UESP. They are kept so nothing is lost; set one to “to do” to forget it.') }}</p>
                    </template>
                    <x-ui.card>
                        <template x-for="group in section.groups" :key="group.id">
                            <x-quests.group />
                        </template>
                    </x-ui.card>
                </section>
            </template>

            <template x-if="view.empty">
                <p class="py-10 text-center text-[14px] text-muted">{{ __('No quests match this filter. Change the filter or clear the search.') }}</p>
            </template>
        </div>

        <template x-if="toast">
            <div role="status" aria-live="polite"
                class="fixed inset-x-4 z-40 mx-auto flex max-w-xl items-center gap-2.5 rounded-2xl bg-ink py-1.5 pl-4 pr-1.5 min-h-[52px] text-[14px] leading-snug text-cream shadow-[0_6px_20px_rgba(31,27,22,0.25)] bottom-[calc(5.5rem+env(safe-area-inset-bottom))] lg:bottom-6 lg:left-[320px]">
                <span class="min-w-0 flex-1" x-text="toast.text"></span>
                <button type="button" x-on:click="undo()" class="h-10 shrink-0 rounded-xl px-3.5 text-[14px] font-semibold text-[#F4C7B9] dark:text-terracotta">{{ __('Undo') }}</button>
            </div>
        </template>

        <template x-if="pendingImport">
            <x-ui.sheet :title="__('Import progress')" x-close="pendingImport = null">
                <p class="text-[15px] leading-snug text-ink" x-text="t.importConfirm.replace(':title', title)"></p>
                <x-slot:footer>
                    <div class="flex gap-2">
                        <x-ui.button variant="outline" x-on:click="pendingImport = null">{{ __('Cancel') }}</x-ui.button>
                        <x-ui.button x-on:click="confirmImport()">{{ __('Replace') }}</x-ui.button>
                    </div>
                </x-slot:footer>
            </x-ui.sheet>
        </template>
    </div>
</section>

@script
<script>
    Alpine.data('questJournal', (config) => {
        const UNDO_MS = 10000;
        const NO_HEADER = '';
        const emptyView = () => ({
            counts: { all: 0, todo: 0, done: 0, skipped: 0, changed: 0, new: 0 },
            sections: [],
            empty: false,
        });

        let quests = [];
        let questByKey = new Map();
        let newKeys = new Set();
        let tree = [];
        let undoTimer = null;

        const fill = (text, params) => Object.entries(params)
            .reduce((result, [name, value]) => result.replace(':' + name, value), text);

        const buildTree = (source) => {
            const sections = new Map();

            for (const quest of quests) {
                const sectionTitle = quest.section || 'Other Quests';
                const groupName = quest.group || 'Other';
                const header = quest.header || NO_HEADER;

                if (! sections.has(sectionTitle)) sections.set(sectionTitle, new Map());
                const groups = sections.get(sectionTitle);
                if (! groups.has(groupName)) groups.set(groupName, new Map());
                const headers = groups.get(groupName);
                if (! headers.has(header)) headers.set(header, []);
                headers.get(header).push(quest);
            }

            return [...sections].map(([title, groups]) => ({
                title,
                orphan: false,
                groups: [...groups].map(([name, headers]) => {
                    const id = source + '|' + title + '|' + name;

                    return {
                        id,
                        name,
                        orphan: false,
                        parts: [...headers].map(([header, list]) => ({ id: id + '|' + header, name: header, quests: list })),
                    };
                }),
            }));
        };

        return {
            sources: config.sources,
            t: config.t,
            source: null,
            title: '',
            updatedAt: null,
            addedCount: null,
            progress: {},
            filter: 'todo',
            term: '',
            open: {},
            view: emptyView(),
            banner: null,
            toast: null,
            updating: false,
            loading: false,
            pendingImport: null,

            init() {
                this.apply(JSON.parse(this.$el.querySelector('script[data-quest-journal]').textContent));
                this.$watch('term', () => this.refresh());
            },

            destroy() {
                clearTimeout(undoTimer);
            },

            apply(data) {
                this.source = data.source;
                this.title = data.title;
                this.updatedAt = data.updated_at;
                this.addedCount = data.added ? data.added.length : null;
                quests = data.quests;
                quests.forEach((quest) => {
                    quest.search = [quest.name, quest.description, quest.giver, quest.place, quest.header]
                        .join(' ').toLowerCase();
                });
                questByKey = new Map(quests.map((quest) => [quest.key, quest]));
                newKeys = new Set(data.added || []);
                tree = buildTree(data.source);
                this.progress = Array.isArray(data.progress) ? {} : data.progress;
                this.banner = null;
                this.refresh();

                if (! quests.length) {
                    this.show(fill(this.t.noList, { title: data.title }), 'warn', [
                        { label: this.t.update, run: () => this.runUpdate() },
                    ]);
                }
            },

            async load(source) {
                this.hideUndo();
                this.loading = true;
                const data = await this.call('loadJournal', source);
                this.loading = false;

                if (data.error) {
                    this.show(fill(this.t.loadFailed, { message: data.error }), 'error');

                    return;
                }

                this.apply(data);
            },

            async call(method, ...params) {
                try {
                    return (await this.$wire[method](...params)) ?? { error: this.t.noAnswer };
                } catch (error) {
                    return { error: (error && error.message) || this.t.noAnswer };
                }
            },

            show(text, kind = '', actions = []) {
                this.banner = { text, kind, actions };
            },

            meta() {
                if (! this.updatedAt) return this.t.neverUpdated;

                const date = new Date(this.updatedAt).toLocaleString(document.documentElement.lang || undefined);
                const added = this.addedCount === null ? '' : ' · ' + fill(this.t.newInUpdate, { count: this.addedCount });

                return fill(this.t.updated, { date }) + added;
            },

            share(part, total) {
                return total > 0 ? Math.min(100, Math.max(0, (100 * part) / total)).toFixed(1) : 0;
            },

            percent() {
                const { done, all } = this.view.counts;
                const value = all ? (done / all) * 100 : 0;

                return value.toLocaleString(document.documentElement.lang || undefined, {
                    minimumFractionDigits: 1,
                    maximumFractionDigits: 1,
                }) + '%';
            },

            stateOf(key) {
                const entry = this.progress[key];

                return entry ? entry.state : 'todo';
            },

            isChanged(key) {
                const entry = this.progress[key];
                const quest = questByKey.get(key);

                return !! (entry && quest && entry.state === 'skipped' && entry.rev != null && quest.rev != null
                    && entry.rev !== quest.rev);
            },

            matches(key, state, changed) {
                if (this.filter === 'all') return true;
                if (this.filter === 'changed') return changed;
                if (this.filter === 'new') return newKeys.has(key);
                if (this.filter === 'todo' && ! questByKey.has(key)) return false;

                return state === this.filter;
            },

            orphanSection() {
                const orphans = Object.entries(this.progress)
                    .filter(([key]) => ! questByKey.has(key))
                    .map(([key, entry]) => ({
                        key,
                        name: entry.name || key,
                        description: entry.description || '',
                        url: entry.url || '',
                        orphan: true,
                        where: [entry.section, entry.group, entry.header].filter(Boolean).join(' › '),
                        search: [entry.name, entry.description, '', '', entry.header].join(' ').toLowerCase(),
                    }));

                if (! orphans.length) return [];

                const id = this.source + '|Removed|Removed quests';

                return [{
                    title: this.t.removedSection,
                    orphan: true,
                    groups: [{
                        id,
                        name: this.t.removedGroup,
                        orphan: true,
                        parts: [{ id: id + '|', name: NO_HEADER, quests: orphans }],
                    }],
                }];
            },

            refresh() {
                const term = this.term.trim().toLowerCase();
                const counts = { all: quests.length, todo: 0, done: 0, skipped: 0, changed: 0, new: newKeys.size };
                const open = { ...this.open };
                const sections = [];

                for (const section of [...tree, ...this.orphanSection()]) {
                    const groups = [];

                    for (const group of section.groups) {
                        const parts = [];
                        const keys = [];
                        let groupDone = 0;

                        for (const part of group.parts) {
                            const rows = [];
                            const partKeys = [];
                            let partDone = 0;

                            for (const quest of part.quests) {
                                const state = this.stateOf(quest.key);
                                const changed = this.isChanged(quest.key);

                                partKeys.push(quest.key);
                                if (state === 'done') partDone++;

                                if (! section.orphan) {
                                    if (state === 'done') counts.done++;
                                    if (state === 'skipped') counts.skipped++;
                                    if (changed) counts.changed++;
                                }

                                if (this.matches(quest.key, state, changed) && (! term || quest.search.includes(term))) {
                                    rows.push({
                                        q: quest,
                                        state,
                                        changed,
                                        isNew: newKeys.has(quest.key),
                                        diff: changed
                                            ? config.uesp + '/w/index.php?diff=' + quest.rev + '&oldid=' + this.progress[quest.key].rev
                                            : '',
                                    });
                                }
                            }

                            keys.push(...partKeys);
                            groupDone += partDone;

                            if (term && part.name !== NO_HEADER) open[part.id] = rows.length > 0;

                            if (rows.length) {
                                parts.push({
                                    id: part.id,
                                    name: part.name,
                                    keys: partKeys,
                                    done: partDone,
                                    total: partKeys.length,
                                    rows,
                                });
                            }
                        }

                        if (term) open[group.id] = parts.length > 0;

                        if (parts.length) {
                            groups.push({
                                id: group.id,
                                name: group.name,
                                orphan: group.orphan,
                                keys,
                                done: groupDone,
                                total: keys.length,
                                parts,
                            });
                        }
                    }

                    if (groups.length) sections.push({ title: section.title, orphan: section.orphan, groups });
                }

                counts.todo = counts.all - counts.done - counts.skipped;
                this.open = open;
                this.view = { counts, sections, empty: quests.length > 0 && sections.length === 0 };
            },

            toggle(id) {
                this.open[id] = ! this.open[id];
            },

            setAllOpen(open) {
                const next = { ...this.open };

                this.view.sections.forEach((section) => section.groups.forEach((group) => {
                    next[group.id] = open;
                    group.parts.forEach((part) => {
                        if (part.name !== NO_HEADER) next[part.id] = open;
                    });
                }));

                this.open = next;
            },

            setFilter(filter) {
                this.filter = filter;
                this.refresh();

                if (filter === 'changed' || filter === 'new') this.setAllOpen(true);
            },

            applyChanged(changed) {
                for (const [key, entry] of Object.entries(changed || {})) {
                    if (entry) this.progress[key] = entry;
                    else delete this.progress[key];
                }
            },

            describe(keys, one, many, state) {
                const first = questByKey.get(keys[0]) || this.progress[keys[0]];
                const label = state ? config.states[state] : '';

                return keys.length === 1
                    ? fill(one, { name: first && first.name ? first.name : keys[0], state: label })
                    : fill(many, { count: keys.length, state: label });
            },

            showUndo(source, before, text) {
                clearTimeout(undoTimer);
                this.toast = { source, before, text };
                undoTimer = setTimeout(() => this.hideUndo(), UNDO_MS);
            },

            hideUndo() {
                clearTimeout(undoTimer);
                this.toast = null;
            },

            undoKey(event) {
                if ((event.ctrlKey || event.metaKey) && event.key === 'z' && this.toast
                    && ! event.target.closest('input, textarea')) {
                    event.preventDefault();
                    this.undo();
                }
            },

            async undo() {
                if (! this.toast) return;

                const { source, before } = this.toast;
                this.hideUndo();
                const result = await this.call('restoreEntries', source, before);

                if (source !== this.source) return;

                if (result.error) {
                    await this.load(this.source);
                    this.show(fill(this.t.undoFailed, { message: result.error }), 'error');

                    return;
                }

                this.applyChanged(result.changed);
                this.refresh();
            },

            async save(keys, state) {
                if (this.updating || this.loading) return;

                const source = this.source;
                keys = [...keys];

                keys.forEach((key) => {
                    const current = this.progress[key];

                    if (state === 'todo') {
                        delete this.progress[key];
                    } else if (! current || current.state !== state) {
                        const quest = questByKey.get(key);
                        this.progress[key] = { ...(current || {}), state, rev: quest ? quest.rev : null };
                    }
                });
                this.refresh();

                const result = await this.call('markQuests', source, keys, state);

                if (source !== this.source) return;

                if (result.error) {
                    await this.load(this.source);
                    this.show(fill(this.t.savingFailed, { message: result.error }), 'error');

                    return;
                }

                this.applyChanged(result.changed);
                const changedKeys = Object.keys(result.changed || {});

                if (changedKeys.length) {
                    const text = this.describe(changedKeys, this.t.markedOne, this.t.markedMany, state);
                    this.showUndo(source, result.before, text);
                }

                this.refresh();
            },

            async acknowledge(keys) {
                if (this.updating || this.loading) return;

                const source = this.source;
                const result = await this.call('keepSkipped', source, keys);

                if (source !== this.source) return;

                if (result.error) {
                    this.show(fill(this.t.keepFailed, { message: result.error }), 'error');
                } else {
                    this.applyChanged(result.changed);
                    const changedKeys = Object.keys(result.changed || {});

                    if (changedKeys.length) {
                        const text = this.describe(changedKeys, this.t.keptOne, this.t.keptMany);
                        this.showUndo(source, result.before, text);
                    }
                }

                this.refresh();
            },

            async runUpdate() {
                if (this.updating) return;

                const source = this.source;
                this.updating = true;
                this.hideUndo();
                this.show(this.t.downloading);
                const result = await this.call('updateFromUesp', source);
                this.updating = false;

                if (source !== this.source) return;

                if (result.error) {
                    this.show(fill(this.t.updateFailed, { message: result.error }), 'error');

                    return;
                }

                await this.load(source);

                const summary = result.summary;
                const parts = [fill(this.t.updatedSummary, {
                    total: summary.total,
                    added: summary.added.length,
                    removed: summary.removed.length,
                })];

                if (summary.moved.length) parts.push(fill(this.t.moved, { count: summary.moved.length }));
                if (summary.orphaned.length) parts.push(fill(this.t.orphaned, { count: summary.orphaned.length }));

                const changed = this.view.counts.changed;
                const text = parts.join(', ') + '. ' + fill(this.t.changedCount, { count: changed });

                this.show(text, changed ? 'warn' : '', changed
                    ? [{ label: this.t.showChanged, run: () => this.setFilter('changed') }]
                    : []);
            },

            exportProgress() {
                this.$wire.exportProgress(this.source);
            },

            pickImport(event) {
                const file = event.target.files[0];

                if (! file) return;

                const reader = new FileReader();

                reader.onload = () => {
                    event.target.value = '';

                    try {
                        this.pendingImport = { source: this.source, data: JSON.parse(reader.result) };
                    } catch (error) {
                        this.show(fill(this.t.importFailed, { message: this.t.notJson }), 'error');
                    }
                };
                reader.readAsText(file);
            },

            async confirmImport() {
                const { source, data } = this.pendingImport;
                this.pendingImport = null;
                this.hideUndo();
                const result = await this.call('importProgress', source, data);

                if (result.error) {
                    this.show(fill(this.t.importFailed, { message: result.error }), 'error');

                    return;
                }

                if (source === this.source) await this.load(source);
            },
        };
    });
</script>
@endscript
