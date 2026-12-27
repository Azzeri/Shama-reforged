<?php

use App\Dashboard\Dashboard;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Igdb\IgdbUnavailable;
use App\Dashboard\Screens\ChangeField;
use App\Dashboard\Screens\DataCompleteness;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::app')] class extends Component {
    private const MISSING = '';

    private const STALE = 'nieaktualne';

    private const SEQUELS = 'kontynuacje';

    #[Url(as: 'zakladka', except: '')]
    public string $tab = self::MISSING;

    /** What the last decision about a change did. */
    public ?string $notice = null;

    public ?string $error = null;

    /**
     * Sequel suggestions still waiting for a decision; null until they are fetched from the game database.
     *
     * @var list<array{gameId: int, previousId: int, series: ?string}>|null
     */
    public ?array $suggestions = null;

    public function render()
    {
        return $this->view()->title(__('Data review'));
    }

    public function updatedTab(): void
    {
        $this->notice = null;
        $this->error = null;
    }

    public function showsStale(): bool
    {
        return $this->tab === self::STALE;
    }

    public function showsSequels(): bool
    {
        return $this->tab === self::SEQUELS;
    }

    /**
     * @return array<string, string> tab value => label
     */
    #[Computed]
    public function tabs(): array
    {
        return [
            self::MISSING => __('Incomplete') . ' · ' . count($this->completeness->incomplete),
            self::STALE => __('Outdated') . ' · ' . count($this->changes),
            self::SEQUELS => __('Sequels'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>> the library by game id
     */
    #[Computed]
    public function games(): array
    {
        return array_column(Dashboard::games()->library(Dashboard::today()), null, 'id');
    }

    #[Computed]
    public function completeness(): DataCompleteness
    {
        return DataCompleteness::of(array_values($this->games), Dashboard::today());
    }

    /**
     * @return list<array<string, mixed>> changes in the game database waiting for a decision
     */
    #[Computed]
    public function changes(): array
    {
        return Dashboard::refresh()->pending();
    }

    /** Takes the value from the game database. */
    public function accept(int $gameId, string $field): void
    {
        $this->resolve($gameId, $field, true);
    }

    /** Keeps my value; the change does not come back until the game database changes again. */
    public function keep(int $gameId, string $field): void
    {
        $this->resolve($gameId, $field, false);
    }

    public function loadSequels(): void
    {
        $this->error = null;
        try {
            $this->suggestions = Dashboard::sequels()->list();
        } catch (IgdbUnavailable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function acceptSequel(int $gameId, int $previousId): void
    {
        $this->error = null;
        if ($this->isSuggested($gameId, $previousId)) {
            $this->linkSequel($gameId, $previousId);
        }
    }

    public function rejectSequel(int $gameId, int $previousId): void
    {
        $this->error = null;
        if ($this->isSuggested($gameId, $previousId)) {
            Dashboard::sequels()->reject($gameId, $previousId);
            $this->dropSuggestion($gameId, $previousId);
        }
    }

    public function acceptAllSequels(): void
    {
        $this->error = null;
        foreach ($this->suggestions ?? [] as $suggestion) {
            $this->linkSequel($suggestion['gameId'], $suggestion['previousId']);
        }
    }

    private function resolve(int $gameId, string $field, bool $accept): void
    {
        $this->notice = null;
        $title = $this->games[$gameId]['title'] ?? '';
        $label = ChangeField::labelOf($field, $field);
        $done = $accept ? Dashboard::refresh()->accept($gameId, $field) : Dashboard::refresh()->reject($gameId, $field);
        unset($this->games, $this->completeness, $this->changes, $this->tabs);
        if ($done) {
            $this->notice = __($accept ? 'Change accepted: :what' : 'Your version kept: :what', [
                'what' => $title . ' – ' . mb_strtolower($label),
            ]);
        }
    }

    private function linkSequel(int $gameId, int $previousId): void
    {
        try {
            if (Dashboard::games()->update($gameId, ['sequelOf' => $previousId])) {
                $this->dropSuggestion($gameId, $previousId);
            }
        } catch (ValidationError $e) {
            $this->error = $e->getMessage();
        }
        unset($this->games, $this->completeness);
    }

    private function isSuggested(int $gameId, int $previousId): bool
    {
        foreach ($this->suggestions ?? [] as $suggestion) {
            if ($suggestion['gameId'] === $gameId && $suggestion['previousId'] === $previousId) {
                return true;
            }
        }

        return false;
    }

    private function dropSuggestion(int $gameId, int $previousId): void
    {
        $this->suggestions = array_values(array_filter(
            $this->suggestions ?? [],
            static fn (array $s): bool => $s['gameId'] !== $gameId || $s['previousId'] !== $previousId,
        ));
    }
}; ?>

@use('App\Dashboard\Screens\PartialDateText')
@use('App\Dashboard\Screens\ReviewStatus')
<section class="w-full space-y-4 lg:max-w-[1180px] lg:space-y-6 lg:px-6 lg:pt-5">
    <div class="space-y-1.5">
        <x-ui.page-header :title="__('Data review')" />
        <p class="text-[14px] text-muted">{{ __('Gaps to fill in, changes from the game database and sequels to confirm.') }}</p>
    </div>

    <x-ui.segmented model="tab" :value="$tab" :options="$this->tabs" aria-label="{{ __('Kind') }}" class="lg:max-w-[560px]" />

    @if ($error)
    <div role="alert" class="rounded-[14px] border border-today-border bg-today px-3.5 py-3 text-[14px] font-medium text-today-ink">{{ $error }}</div>
    @endif

    @if ($this->showsStale())
    {{-- Outdated: the game database has other data than I do --}}
    <div class="space-y-3" wire:key="tab-stale">
        <p class="max-w-[760px] text-[14px] text-muted">{{ __('The game database has different data than you. Accept the change or keep your version. A rejected change will not return until the data in the database changes again.') }}</p>
        @if ($notice)
        <div role="status" class="rounded-[14px] bg-sage-light px-3.5 py-3 text-[14px] font-medium text-forest">{{ $notice }}</div>
        @endif
        @forelse ($this->changes as $change)
        @continue(! isset($this->games[$change['gameId']]))
        <x-ui.card wire:key="change-{{ $change['gameId'] }}-{{ $change['field'] }}" class="flex flex-col gap-3 p-3.5 lg:flex-row lg:items-center lg:gap-5 lg:px-5">
            <x-games.review.game-line :game="$this->games[$change['gameId']]" class="lg:w-[30%] lg:shrink-0" :hint="ChangeField::labelOf($change['field'], $change['label']) . ' · ' . __('changed in the database :date', ['date' => PartialDateText::day($change['detectedAt'])])" />
            <div class="flex min-w-0 flex-1 gap-2.5">
                <x-games.review.value :field="$change['field']" :value="$change['mine']" :label="__('Yours')" local />
                <x-games.review.value :field="$change['field']" :value="$change['api']" :label="__('From the game database')" strong />
            </div>
            <div class="flex shrink-0 gap-2">
                <button type="button" wire:click="keep({{ $change['gameId'] }}, '{{ $change['field'] }}')" wire:loading.attr="disabled" class="inline-flex h-10 flex-1 items-center justify-center rounded-full border border-field bg-surface px-3.5 text-[14px] font-semibold whitespace-nowrap text-ink disabled:opacity-45">{{ __('Keep mine') }}</button>
                <button type="button" wire:click="accept({{ $change['gameId'] }}, '{{ $change['field'] }}')" wire:loading.attr="disabled" class="inline-flex h-10 flex-1 items-center justify-center rounded-full bg-terracotta px-3.5 text-[14px] font-semibold whitespace-nowrap text-white hover:bg-terracotta-dark disabled:opacity-45">{{ __('Accept') }}</button>
            </div>
        </x-ui.card>
        @empty
        <x-ui.card class="px-4 py-8 text-center text-[15px] text-muted">{{ __('Everything reviewed.') }}</x-ui.card>
        @endforelse
    </div>
    @elseif ($this->showsSequels())
    {{-- Sequels: pairs from one series that both wait in the queue --}}
    <div class="space-y-3" wire:key="tab-sequels" @if ($suggestions === null && ! $error) wire:init="loadSequels" @endif>
        @if ($suggestions === null)
        @unless ($error)
        <p role="status" class="text-[14px] text-muted">{{ __('Checking the series in the game database…') }}</p>
        @endunless
        @else
        <div class="flex flex-col gap-3 lg:flex-row lg:items-start">
            <p class="max-w-[760px] flex-1 text-[14px] text-muted">{{ __('Games from the same series that both wait in the queue. A confirmed sequel hides in To play, To buy and To check until you finish or drop the previous part. Other links can be set on the game page.') }}</p>
            @if (count($suggestions) > 1)
            <button type="button" wire:click="acceptAllSequels" wire:loading.attr="disabled" class="inline-flex h-10 shrink-0 items-center justify-center rounded-full border border-field bg-surface px-3.5 text-[14px] font-semibold whitespace-nowrap text-ink disabled:opacity-45">{{ __('Confirm all (:count)', ['count' => count($suggestions)]) }}</button>
            @endif
        </div>
        @forelse ($suggestions as $suggestion)
        @continue(! isset($this->games[$suggestion['gameId']], $this->games[$suggestion['previousId']]))
        @php
        $game = $this->games[$suggestion['gameId']];
        $previous = $this->games[$suggestion['previousId']];
        @endphp
        <x-ui.card wire:key="sequel-{{ $game['id'] }}-{{ $previous['id'] }}" class="flex flex-col gap-3 p-3.5 lg:flex-row lg:items-center lg:gap-5 lg:px-5">
            <x-games.review.game-line :game="$game" class="lg:flex-1" :hint="ReviewStatus::label($game['status']) . ($suggestion['series'] ? ' · ' . __('series :name', ['name' => $suggestion['series']]) : '')" />
            <div class="flex min-w-0 flex-col gap-1.5 lg:flex-1 lg:flex-row lg:items-center lg:gap-3">
                <span class="shrink-0 text-[13px] text-muted">{{ __('sequel of') }}</span>
                <x-games.review.game-line :game="$previous" :hint="ReviewStatus::label($previous['status'])" />
            </div>
            <div class="flex shrink-0 gap-2">
                <button type="button" wire:click="rejectSequel({{ $game['id'] }}, {{ $previous['id'] }})" wire:loading.attr="disabled" class="inline-flex h-10 flex-1 items-center justify-center rounded-full border border-field bg-surface px-3.5 text-[14px] font-semibold whitespace-nowrap text-ink disabled:opacity-45">{{ __('Not this one') }}</button>
                <button type="button" wire:click="acceptSequel({{ $game['id'] }}, {{ $previous['id'] }})" wire:loading.attr="disabled" class="inline-flex h-10 flex-1 items-center justify-center rounded-full bg-terracotta px-3.5 text-[14px] font-semibold whitespace-nowrap text-white hover:bg-terracotta-dark disabled:opacity-45">{{ __('Confirm sequel') }}</button>
            </div>
        </x-ui.card>
        @empty
        <x-ui.card class="px-4 py-8 text-center text-[15px] text-muted">{{ __('No new suggestions.') }}</x-ui.card>
        @endforelse
        @endif
    </div>
    @else
    {{-- Incomplete: completeness of the data and the games that miss something --}}
    @php($report = $this->completeness)
    <div class="space-y-4 lg:space-y-5" wire:key="tab-missing" x-data="{ only: null }">
        <div class="grid gap-3 lg:grid-cols-2 lg:gap-4">
            <x-ui.card class="space-y-2.5 p-3.5 lg:p-5">
                <h2 class="pb-1 text-[15px] font-semibold text-ink">{{ __('Game data completeness') }} <span class="font-medium text-muted">· {{ trans_choice(':count game|:count games', $report->released) }}</span></h2>
                @foreach ($report->data as $row)
                <x-games.review.bar :label="$row['field']->label()" :have="$row['have']" :all="$report->released" tone="check" />
                @endforeach
                @if ($report->upcoming > 0)
                <p class="pt-1 text-[13px] text-muted">{{ trans_choice('Without :count game before its release – not everything is known about it.|Without :count games before their release – not everything is known about them.', $report->upcoming) }}</p>
                @endif
            </x-ui.card>
            <x-ui.card class="space-y-2.5 p-3.5 lg:p-5">
                <h2 class="pb-1 text-[15px] font-semibold text-ink">{{ __('My history') }} <span class="font-medium text-muted">· {{ trans_choice(':count owned game, optional|:count owned games, optional', $report->owned) }}</span></h2>
                @foreach ($report->history as $row)
                <x-games.review.bar :label="$row['field']->label()" :have="$row['have']" :all="$row['all']" />
                @endforeach
            </x-ui.card>
        </div>

        @if ($report->incomplete === [])
        <x-ui.card class="px-4 py-8 text-center text-[15px] text-muted">{{ __('All games have complete data.') }}</x-ui.card>
        @else
        <div role="group" aria-label="{{ __('Missing') }}" class="-mx-4 flex items-center gap-2 overflow-x-auto px-4 pb-1 lg:mx-0 lg:flex-wrap lg:px-0">
            <span class="shrink-0 text-[13px] text-muted">{{ __('Missing') }}:</span>
            <button type="button" x-on:click="only = null" x-bind:aria-pressed="only === null" class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border px-3.5 text-[14px] font-medium whitespace-nowrap transition-colors" x-bind:class="only === null ? 'border-ink bg-ink text-surface' : 'border-field bg-surface text-ink'">{{ __('Everything') }}<span class="font-normal opacity-75">{{ count($report->incomplete) }}</span></button>
            @foreach ($report->gaps as $gap)
            <button type="button" x-on:click="only = only === '{{ $gap['field']->value }}' ? null : '{{ $gap['field']->value }}'" x-bind:aria-pressed="only === '{{ $gap['field']->value }}'" class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border px-3.5 text-[14px] font-medium whitespace-nowrap transition-colors" x-bind:class="only === '{{ $gap['field']->value }}' ? 'border-ink bg-ink text-surface' : 'border-field bg-surface text-ink'">{{ $gap['field']->label() }}<span class="font-normal opacity-75">{{ $gap['missing'] }}</span></button>
            @endforeach
        </div>

        <x-ui.card>
            <div class="hidden grid-cols-[2.25rem_minmax(0,2fr)_minmax(0,1fr)_minmax(0,2.4fr)_6.5rem] items-center gap-3 border-b border-divider px-5 py-2.5 text-[11px] font-semibold uppercase tracking-[0.09em] text-muted lg:grid">
                <span></span><span>{{ __('Game') }}</span><span>{{ __('Status') }}</span><span>{{ __('Missing') }}</span><span></span>
            </div>
            @foreach ($report->incomplete as $row)
            <a href="{{ route('games.show', $row['game']['id']) }}" wire:navigate wire:key="missing-{{ $row['game']['id'] }}" x-show="only === null || @js(array_map(fn ($field) => $field->value, $row['missing'])).includes(only)" class="flex items-center gap-3 border-b border-divider px-3.5 py-2.5 last:border-b-0 lg:grid lg:grid-cols-[2.25rem_minmax(0,2fr)_minmax(0,1fr)_minmax(0,2.4fr)_6.5rem] lg:px-5">
                <x-games.review.thumb :game="$row['game']" />
                <span class="flex min-w-0 flex-1 flex-col gap-1 lg:contents">
                    <span class="text-[15px] font-semibold leading-snug text-ink">{{ $row['game']['title'] }}</span>
                    <span class="text-[13px] text-muted lg:text-[14px]">{{ ReviewStatus::label($row['game']['status']) }}</span>
                    <span class="flex flex-wrap gap-1.5">
                        @foreach ($row['missing'] as $field)
                        <x-ui.badge tone="watch">{{ mb_strtolower($field->label()) }}</x-ui.badge>
                        @endforeach
                    </span>
                </span>
                <span class="hidden h-9 items-center justify-center rounded-full border border-field bg-surface px-3 text-[13px] font-semibold text-ink lg:inline-flex">{{ __('Fill in') }}</span>
                <x-icon.chevron-right class="size-[18px] text-faint lg:hidden" />
            </a>
            @endforeach
        </x-ui.card>
        @endif
    </div>
    @endif
</section>
