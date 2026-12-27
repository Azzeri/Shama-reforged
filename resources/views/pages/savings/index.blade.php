<?php

use App\Dashboard\Dashboard;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Savings\SavingsProjection;
use App\Dashboard\Savings\SavingsService;
use App\Dashboard\SavingsScreens\BalanceChart;
use App\Dashboard\SavingsScreens\GoalStatusText;
use App\Dashboard\SavingsScreens\Money;
use App\Dashboard\SavingsScreens\ScreenDate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::app')] class extends Component {
    /** Error bag keys: one per form, so the message shows next to the form it belongs to. */
    public const ERROR_ENTRY = 'entry';

    public const ERROR_GOAL = 'goal';

    public const ERROR_PAYDAY = 'payday';

    /** The goal (simulation) the banner, tiles and chart describe; null = the first one. */
    #[Url(as: 'symulacja')]
    public ?string $selectedId = null;

    public string $entryDate = '';

    public string $entryBalance = '';

    public string $entryNote = '';

    public bool $goalSheetOpen = false;

    /** null = the sheet adds a new goal. */
    public ?string $editingGoalId = null;

    public string $goalName = '';

    public string $goalAmount = '';

    public string $goalDate = '';

    public string $paydayDay = '';

    public function mount(): void
    {
        $this->entryDate = Dashboard::today();
        $this->paydayDay = (string) $this->overview['paydayDay'];
    }

    public function render()
    {
        return $this->view()->title(__('Savings'));
    }

    /**
     * Everything the screen shows: goals with projections, the payday and balance entries (newest first).
     *
     * @return array{goals: list<array<string, mixed>>, paydayDay: int, entries: list<array<string, mixed>>}
     */
    #[Computed]
    public function overview(): array
    {
        return Dashboard::savings()->overview(Dashboard::today());
    }

    /**
     * The chosen goal, or the first one when nothing (or a goal that no longer exists) is chosen.
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function goal(): ?array
    {
        $goals = $this->overview['goals'];

        return collect($goals)->firstWhere('id', $this->selectedId) ?? $goals[0] ?? null;
    }

    public function selectGoal(string $id): void
    {
        $this->selectedId = $id;
    }

    public function saveEntry(): void
    {
        $this->resetErrorBag();

        try {
            Dashboard::savings()
                ->saveEntry($this->entryDate, $this->entryBalance, $this->entryNote, Dashboard::today());
        } catch (ValidationError $e) {
            $this->addError(self::ERROR_ENTRY, $e->getMessage());

            return;
        }

        $this->reset('entryBalance', 'entryNote');
        $this->refreshOverview();
    }

    public function deleteEntry(string $date): void
    {
        Dashboard::savings()->deleteEntry($date);
        $this->refreshOverview();
    }

    public function openGoal(?string $id = null): void
    {
        $this->resetErrorBag();
        $goal = $id === null ? null : collect($this->overview['goals'])->firstWhere('id', $id);

        $this->editingGoalId = $goal['id'] ?? null;
        $this->goalName = $goal['name'] ?? '';
        $this->goalAmount = $goal ? Money::input($goal['targetAmount']) : '';
        $this->goalDate = $goal['targetDate'] ?? '';
        $this->goalSheetOpen = true;
    }

    public function closeGoal(): void
    {
        $this->goalSheetOpen = false;
        $this->resetErrorBag();
    }

    public function saveGoal(): void
    {
        if ($this->editingGoalId === null) {
            $this->saveGoalAsNew();

            return;
        }

        $this->resetErrorBag();

        try {
            Dashboard::savings()->updateGoal($this->editingGoalId, $this->goalName, $this->goalAmount, $this->goalDate);
        } catch (ValidationError $e) {
            $this->addError(self::ERROR_GOAL, $e->getMessage());

            return;
        }

        $this->goalSheetOpen = false;
        $this->refreshOverview();
    }

    /**
     * Adds a goal with the typed values and leaves the edited one as it was; the new goal becomes the chosen one.
     */
    public function saveGoalAsNew(): void
    {
        $this->resetErrorBag();

        try {
            $this->selectedId = Dashboard::savings()->createGoal($this->goalName, $this->goalAmount, $this->goalDate);
        } catch (ValidationError $e) {
            $this->addError(self::ERROR_GOAL, $e->getMessage());

            return;
        }

        $this->goalSheetOpen = false;
        $this->refreshOverview();
    }

    public function deleteGoal(): void
    {
        if ($this->editingGoalId === null) {
            return;
        }

        $this->resetErrorBag();

        try {
            Dashboard::savings()->deleteGoal($this->editingGoalId);
        } catch (ValidationError $e) {
            $this->addError(self::ERROR_GOAL, $e->getMessage());

            return;
        }

        if ($this->selectedId === $this->editingGoalId) {
            $this->selectedId = null;
        }

        $this->goalSheetOpen = false;
        $this->refreshOverview();
    }

    /**
     * Swaps the goal with its neighbour: -1 moves it up, 1 down.
     */
    public function moveGoal(string $id, int $by): void
    {
        $ids = array_column($this->overview['goals'], 'id');
        $index = array_search($id, $ids, true);
        $other = $index === false ? null : $index + ($by < 0 ? -1 : 1);

        if ($other === null || ! isset($ids[$other])) {
            return;
        }

        [$ids[$index], $ids[$other]] = [$ids[$other], $ids[$index]];

        Dashboard::savings()->reorderGoals($ids);
        $this->refreshOverview();
    }

    public function savePayday(): void
    {
        $this->resetErrorBag();

        try {
            Dashboard::savings()->savePayday($this->paydayDay);
        } catch (ValidationError $e) {
            $this->addError(self::ERROR_PAYDAY, $e->getMessage());

            return;
        }

        $this->refreshOverview();
        $this->paydayDay = (string) $this->overview['paydayDay'];
    }

    private function refreshOverview(): void
    {
        unset($this->overview, $this->goal);
    }
}; ?>

@php
$overview = $this->overview;
$goals = $overview['goals'];
$entries = $overview['entries'];
$goal = $this->goal;
$projection = $goal['projection'] ?? null;
$label = 'block text-[11px] font-semibold uppercase tracking-[0.09em] text-muted mb-2';
$field = 'w-full bg-field-bg';
$errorBox = 'rounded-[12px] bg-today px-3 py-2.5 text-[14px] text-today-ink';
$dash = '—';
@endphp

<section class="w-full space-y-4 lg:space-y-5">
    <x-ui.page-header :title="__('Savings')">
        <x-ui.pill wire:click="openGoal">{{ __('Add simulation') }}</x-ui.pill>
    </x-ui.page-header>

    @if ($goal)
    <x-savings.status-banner :goal="$goal" :show-name="count($goals) > 1" />

    <div class="flex flex-col gap-2">
        <div class="flex items-baseline justify-between gap-3 text-[14px]">
            <span class="font-semibold text-ink">{{ Money::whole($projection['currentBalance']) }} <span class="font-normal text-muted">{{ __('of :amount', ['amount' => Money::whole($projection['targetAmount'])]) }}</span></span>
            <span class="font-semibold text-forest">{{ Money::percent($projection['percent']) }}%</span>
        </div>
        <x-ui.progress :value="$projection['currentBalance']" :total="$projection['targetAmount']" thick />
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
        <x-ui.stat
            :label="__('To put aside each month')"
            :value="$projection['requiredMonthly'] === null ? $dash : Money::whole($projection['requiredMonthly'])"
            :hint="__('paydays left: :count', ['count' => $projection['remainingPaydays']]) . ($projection['nextPayday'] ? ' ' . __('(next :date)', ['date' => ScreenDate::day($projection['nextPayday'])]) : '')" />
        <x-ui.stat
            :label="__('You put aside on average')"
            :value="$projection['averageMonthly'] === null ? $dash : Money::whole($projection['averageMonthly'])"
            :tone="$projection['averageMonthly'] !== null && $projection['requiredMonthly'] !== null && $projection['averageMonthly'] >= $projection['requiredMonthly'] ? 'forest' : 'ink'"
            :hint="__('average of the last months (max. :count)', ['count' => SavingsProjection::PACE_PERIODS])" />
        <x-ui.stat
            :label="__('Balance')"
            :value="Money::whole($projection['currentBalance'])"
            :hint="__(':percent% of the goal', ['percent' => Money::percent($projection['percent'])])" />
        <x-ui.stat
            :label="__('Short of the goal')"
            :value="Money::whole($projection['remainingAmount'])"
            :hint="__('goal :amount by :date', ['amount' => Money::whole($projection['targetAmount']), 'date' => ScreenDate::day($goal['targetDate'])])" />
    </div>

    <section aria-label="{{ __('Simulations') }}">
        <x-ui.eyebrow>{{ __('Simulations') }}</x-ui.eyebrow>

        {{-- Phone: a list of rows. --}}
        <x-ui.card class="lg:hidden divide-y divide-divider">
            @foreach ($goals as $row)
            <div wire:key="goal-row-{{ $row['id'] }}" class="flex flex-col gap-2 px-3.5 py-3 {{ $row['id'] === $goal['id'] ? 'bg-selected' : '' }}">
                <button type="button" wire:click="selectGoal(@js($row['id']))" aria-pressed="{{ $row['id'] === $goal['id'] ? 'true' : 'false' }}" class="flex flex-col gap-1 text-left">
                    <span class="flex items-center justify-between gap-2">
                        <span class="text-[15px] font-semibold text-ink">{{ $row['name'] }}</span>
                        <x-ui.badge :tone="GoalStatusText::tone($row['projection']['status'])">{{ GoalStatusText::short($row['projection']['status']) }}</x-ui.badge>
                    </span>
                    <span class="text-[13px] text-muted">
                        {{ __(':amount by :date', ['amount' => Money::whole($row['targetAmount']), 'date' => ScreenDate::day($row['targetDate'])]) }}
                        @if ($row['projection']['requiredMonthly'] !== null)
                        · {{ __(':amount a month', ['amount' => Money::whole($row['projection']['requiredMonthly'])]) }}
                        @endif
                    </span>
                    @if ($row['projection']['forecastAtTarget'] !== null)
                    <span class="text-[13px] text-muted">{{ __('Forecast for the goal date') }}: {{ Money::whole($row['projection']['forecastAtTarget']) }}</span>
                    @endif
                </button>
                <x-savings.goal-actions :goal="$row" :first="$loop->first" :last="$loop->last" class="self-end" />
            </div>
            @endforeach
        </x-ui.card>

        {{-- Desktop: a table. --}}
        <div class="hidden lg:block overflow-x-auto rounded-[20px] border border-line bg-surface">
            <table class="w-full min-w-[820px] text-left text-[14px]">
                <thead class="bg-field-bg">
                    <tr class="text-[13px] text-ink-soft shadow-[inset_0_-1px_0_var(--color-line)]">
                        <th scope="col" class="px-4 py-3 font-semibold">{{ __('Name') }}</th>
                        <th scope="col" class="px-4 py-3 font-semibold text-right">{{ __('Goal') }}</th>
                        <th scope="col" class="px-4 py-3 font-semibold">{{ __('By when') }}</th>
                        <th scope="col" class="px-4 py-3 font-semibold text-right">{{ __('Monthly instalment') }}</th>
                        <th scope="col" class="px-4 py-3 font-semibold text-right">{{ __('Forecast for the goal date') }}</th>
                        <th scope="col" class="px-4 py-3 font-semibold">{{ __('Assessment') }}</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('Order and editing') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-divider">
                    @foreach ($goals as $row)
                    <tr wire:key="goal-table-{{ $row['id'] }}" wire:click="selectGoal(@js($row['id']))" class="cursor-pointer {{ $row['id'] === $goal['id'] ? 'bg-selected' : 'hover:bg-selected/60' }}">
                        <th scope="row" class="px-4 py-3 font-semibold text-ink">
                            <button type="button" wire:click.stop="selectGoal(@js($row['id']))" aria-pressed="{{ $row['id'] === $goal['id'] ? 'true' : 'false' }}" class="text-left">{{ $row['name'] }}</button>
                        </th>
                        <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ Money::whole($row['targetAmount']) }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">{{ ScreenDate::day($row['targetDate']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $row['projection']['requiredMonthly'] === null ? $dash : Money::whole($row['projection']['requiredMonthly']) }}</td>
                        <td class="px-4 py-3 text-right tabular-nums whitespace-nowrap">{{ $row['projection']['forecastAtTarget'] === null ? $dash : Money::whole($row['projection']['forecastAtTarget']) }}</td>
                        <td class="px-4 py-3"><x-ui.badge :tone="GoalStatusText::tone($row['projection']['status'])">{{ GoalStatusText::short($row['projection']['status']) }}</x-ui.badge></td>
                        <td class="px-4 py-2 text-right whitespace-nowrap"><x-savings.goal-actions :goal="$row" :first="$loop->first" :last="$loop->last" /></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @php
    $phoneChart = BalanceChart::build($entries, $goal, 360, 240, 56);
    $desktopChart = BalanceChart::build($entries, $goal, 760, 280, 64);
    @endphp
    @if ($phoneChart && $desktopChart)
    <section aria-label="{{ __('Balance against the plan') }}" wire:key="chart-{{ $goal['id'] }}">
        <x-ui.eyebrow>{{ __('Balance against the plan') }}</x-ui.eyebrow>
        <x-ui.card class="p-4 lg:p-5" x-data="{ tip: '' }">
            @php $latest = $entries[0]; @endphp
            <p class="mb-2 min-h-5 text-[13px] text-ink-soft" aria-live="polite">
                <span x-show="tip === ''">{{ __('Latest balance') }}: <strong class="font-semibold text-ink">{{ Money::whole($latest['balance']) }}</strong> · {{ ScreenDate::day($latest['date']) }}</span>
                <strong x-show="tip !== ''" x-text="tip" style="display: none" class="font-semibold text-ink"></strong>
            </p>
            <x-savings.chart :chart="$phoneChart" :goal="$goal" compact class="lg:hidden" />
            <x-savings.chart :chart="$desktopChart" :goal="$goal" class="hidden lg:block" />
            <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1.5 text-[13px] text-ink-soft">
                <span class="flex items-center gap-2"><span class="h-[3px] w-5 rounded-full bg-terracotta"></span>{{ __('balance') }}</span>
                <span class="flex items-center gap-2"><span class="w-5 border-t-2 border-dashed border-terracotta"></span>{{ __('forecast at the current pace') }}</span>
                <span class="flex items-center gap-2"><span class="h-[2px] w-5 rounded-full bg-muted"></span>{{ __('plan (equal instalments)') }}</span>
                <span class="flex items-center gap-2"><span class="w-5 border-t-2 border-dashed border-faint"></span>{{ __('goal :amount', ['amount' => Money::whole($goal['targetAmount'])]) }}</span>
            </div>
        </x-ui.card>
    </section>
    @endif
    @else
    <x-ui.card class="px-5 py-6 text-center">
        <p class="text-[15px] text-ink-soft">{{ __('Add the first goal simulation to see how your saving is going.') }}</p>
        <x-ui.button wire:click="openGoal" class="mt-4 lg:mx-auto lg:w-auto lg:px-6">{{ __('Add simulation') }}</x-ui.button>
    </x-ui.card>
    @endif

    <div class="grid gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:items-start">
        <form wire:submit="saveEntry" aria-label="{{ __('Balance after a transfer') }}">
            <x-ui.eyebrow>{{ __('Balance after a transfer') }}</x-ui.eyebrow>
            <x-ui.card class="space-y-4 p-4 lg:p-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="entry-date" class="{{ $label }}">{{ __('Date') }}</label>
                        <x-ui.text-input id="entry-date" type="date" wire:model="entryDate" max="{{ Dashboard::today() }}" required class="{{ $field }}" />
                    </div>
                    <div>
                        <label for="entry-balance" class="{{ $label }}">{{ __('Savings account balance') }}</label>
                        <div class="relative">
                            <x-ui.text-input id="entry-balance" wire:model="entryBalance" inputmode="decimal" autocomplete="off" placeholder="{{ __('e.g. 25 000') }}" required class="{{ $field }} pr-10" />
                            <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-[15px] text-muted">zł</span>
                        </div>
                    </div>
                </div>
                <div>
                    <label for="entry-note" class="{{ $label }}">{{ __('Note') }} <span class="normal-case tracking-normal font-medium">· {{ __('optional') }}</span></label>
                    <x-ui.text-input id="entry-note" wire:model="entryNote" maxlength="250" class="{{ $field }}" />
                </div>
                @error(self::ERROR_ENTRY)
                <p role="alert" class="{{ $errorBox }}">{{ $message }}</p>
                @enderror
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <span class="text-[13px] text-muted">{{ __('An entry with the same date replaces the earlier one.') }}</span>
                    <x-ui.button type="submit" class="sm:w-auto sm:px-6">{{ __('Save balance') }}</x-ui.button>
                </div>
            </x-ui.card>
        </form>

        <form wire:submit="savePayday" aria-label="{{ __('Payday') }}">
            <x-ui.eyebrow>{{ __('Payday') }}</x-ui.eyebrow>
            <x-ui.card class="space-y-3 p-4 lg:p-5">
                <label for="payday-day" class="block text-[14px] leading-snug text-ink-soft">{{ __('Day of the month the pay comes in (shared by all simulations)') }}</label>
                <div class="flex items-center gap-3">
                    <x-ui.text-input id="payday-day" type="number" wire:model.live="paydayDay" min="1" max="{{ SavingsService::MAX_PAYDAY_DAY }}" inputmode="numeric" required class="{{ $field }} w-24! text-center" />
                    <x-ui.button type="submit" variant="outline" class="w-auto! px-6" :disabled="(int) $paydayDay === $overview['paydayDay']">{{ __('Save') }}</x-ui.button>
                </div>
                @error(self::ERROR_PAYDAY)
                <p role="alert" class="{{ $errorBox }}">{{ $message }}</p>
                @enderror
            </x-ui.card>
        </form>
    </div>

    <section aria-label="{{ __('History') }}">
        <x-ui.eyebrow>{{ __('History') }}</x-ui.eyebrow>
        @if ($entries === [])
        <x-ui.card class="px-4 py-4 text-[14px] text-muted">{{ __('No entries yet. Start by noting the current balance.') }}</x-ui.card>
        @else
        <x-ui.card class="divide-y divide-divider">
            @foreach ($entries as $entry)
            @php $entryDay = ScreenDate::day($entry['date']); @endphp
            <div wire:key="entry-{{ $entry['date'] }}" x-data="{ confirming: false }" class="flex items-center gap-3 py-2.5 pl-4 pr-2.5">
                <div class="min-w-0 flex-1 lg:flex lg:items-baseline lg:gap-4">
                    <div class="flex items-baseline justify-between gap-3 lg:contents">
                        <span class="text-[14px] text-muted lg:w-44 lg:shrink-0">{{ $entryDay }}</span>
                        <span class="text-[15px] font-semibold tabular-nums text-ink lg:w-32 lg:shrink-0 lg:text-right">{{ Money::whole($entry['balance']) }}</span>
                    </div>
                    <div class="flex items-baseline justify-between gap-3 lg:contents">
                        <span class="min-w-0 truncate text-[13px] text-muted lg:order-2 lg:flex-1">{{ $entry['note'] }}</span>
                        <span class="shrink-0 text-[14px] tabular-nums lg:order-1 lg:w-28 lg:text-right {{ $entry['change'] !== null && $entry['change'] < 0 ? 'text-gold-dark' : 'text-forest' }}">
                            @if ($entry['change'] !== null)
                            {{ $entry['change'] >= 0 ? '+' : '−' }}{{ Money::whole(abs($entry['change'])) }}
                            @endif
                        </span>
                    </div>
                </div>
                <button type="button" x-show="! confirming" x-on:click="confirming = true" aria-label="{{ __('Delete the entry of :date', ['date' => $entryDay]) }}" class="flex size-9 shrink-0 items-center justify-center rounded-full text-muted hover:text-ink">
                    <x-icon.x class="size-4" />
                </button>
                <button type="button" x-show="confirming" style="display: none" x-on:click.outside="confirming = false" x-on:keydown.escape="confirming = false" wire:click="deleteEntry(@js($entry['date']))" class="h-9 shrink-0 rounded-full bg-terracotta px-3.5 text-[13px] font-semibold text-white">{{ __('Delete entry') }}</button>
            </div>
            @endforeach
        </x-ui.card>
        @endif
    </section>

    @if ($goalSheetOpen)
    <x-ui.sheet :title="$editingGoalId ? __('Edit simulation') : __('New simulation')" close="closeGoal">
        <form id="goal-form" wire:submit="saveGoal" class="space-y-4">
            <div>
                <label for="goal-name" class="{{ $label }}">{{ __('Name') }}</label>
                <x-ui.text-input id="goal-name" wire:model="goalName" maxlength="60" required class="{{ $field }}" />
            </div>
            <div>
                <label for="goal-amount" class="{{ $label }}">{{ __('Goal amount') }}</label>
                <div class="relative">
                    <x-ui.text-input id="goal-amount" wire:model="goalAmount" inputmode="decimal" autocomplete="off" placeholder="{{ __('e.g. 25 000') }}" required class="{{ $field }} pr-10" />
                    <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-[15px] text-muted">zł</span>
                </div>
            </div>
            <div>
                <label for="goal-date" class="{{ $label }}">{{ __('Goal date') }}</label>
                <x-ui.text-input id="goal-date" type="date" wire:model="goalDate" required class="{{ $field }}" />
            </div>
            @error(self::ERROR_GOAL)
            <p role="alert" class="{{ $errorBox }}">{{ $message }}</p>
            @enderror
            @if ($editingGoalId)
            <div class="space-y-1.5">
                <x-ui.button variant="outline" wire:click="saveGoalAsNew"><x-icon.plus class="size-4" />{{ __('Save as new') }}</x-ui.button>
                <p class="text-[13px] text-muted">{{ __('Leaves this simulation unchanged and adds a new one with the typed values.') }}</p>
            </div>
            @endif
        </form>
        <x-slot:footer>
            @if ($editingGoalId)
            <x-ui.delete-footer :name="$goalName" action="deleteGoal" :can-delete="count($goals) > 1">
                @if (count($goals) <= 1)
                <span class="text-[13px] text-muted">{{ __('The last simulation cannot be deleted') }}</span>
                @endif
                <x-ui.button type="submit" form="goal-form" class="w-auto! px-6">{{ __('Save changes') }}</x-ui.button>
            </x-ui.delete-footer>
            @else
            <x-ui.button type="submit" form="goal-form">{{ __('Add simulation') }}</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.sheet>
    @endif
</section>
