<?php

use App\Dashboard\Dashboard;
use App\Dashboard\Dlc\DlcStatus;
use App\Dashboard\Game\Status;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Price\PriceSourceUnavailable;
use App\Dashboard\PriceScreens\MatchState;
use App\Dashboard\PriceScreens\PriceBoard;
use App\Dashboard\PriceScreens\PriceRule;
use App\Dashboard\PriceScreens\PriceSort;
use App\Dashboard\PriceScreens\PriceText;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::app')] class extends Component {
    #[Url(as: 'q')]
    public string $query = '';

    #[Url]
    public string $sort = PriceSort::Standard->value;

    #[Url]
    public bool $desc = false;

    public ?string $error = null;

    /** @var list<int> items with the details (other offers, bundles, match) unfolded */
    public array $opened = [];

    public ?int $thresholdId = null;

    /** Empty = the default rule from the settings. */
    public string $thresholdRule = '';

    public string $thresholdCut = '';

    public string $thresholdAmount = '';

    public ?int $boughtId = null;

    public string $boughtDate = '';

    public string $boughtPrice = '';

    #[Computed]
    public function board(): PriceBoard
    {
        return PriceBoard::make();
    }

    /**
     * @return array{interval: int, rule: string, cut: int, skipKeyshops: bool, showEditions: bool,
     *     lastCheckAt: ?string}
     */
    #[Computed]
    public function settings(): array
    {
        return $this->board->settings();
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function items(): array
    {
        return $this->board->items();
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function visible(): array
    {
        return PriceBoard::search(PriceBoard::sort($this->items, $this->order(), $this->desc), $this->query);
    }

    public function updatedSort(): void
    {
        $this->desc = false;
    }

    public function sortBy(string $key): void
    {
        $sort = PriceSort::tryFrom($key) ?? PriceSort::Standard;
        $this->desc = $sort === $this->order() && $sort !== PriceSort::Standard && ! $this->desc;
        $this->sort = $sort->value;
    }

    /**
     * Full check in the outside price sources; it can take a while.
     */
    public function check(): void
    {
        $this->error = null;
        if (! $this->board->configured()) {
            $this->error = __('The IsThereAnyDeal key is missing.');

            return;
        }
        $this->outside(fn () => Dashboard::prices()->check());
    }

    public function rematch(int $itemId): void
    {
        $this->error = null;
        if ($this->item($itemId) !== null) {
            $this->outside(fn () => Dashboard::prices()->rematch($itemId));
        }
    }

    public function toggleDetails(int $itemId): void
    {
        $this->opened = in_array($itemId, $this->opened, true)
            ? array_values(array_diff($this->opened, [$itemId]))
            : [...$this->opened, $itemId];
    }

    public function openThreshold(int $itemId): void
    {
        $item = $this->item($itemId);
        if ($item === null) {
            return;
        }
        $this->thresholdId = $itemId;
        $this->thresholdRule = $item['ruleCustom'] ? (string) $item['rule'] : '';
        $this->thresholdCut = (string) ($item['cutThreshold'] ?? $this->settings['cut']);
        $this->thresholdAmount = PriceText::moneyInput($item['amountThreshold']);
        $this->resetErrorBag();
    }

    public function closeThreshold(): void
    {
        $this->thresholdId = null;
    }

    public function saveThreshold(): void
    {
        if ($this->thresholdId === null || $this->item($this->thresholdId) === null) {
            return;
        }
        $rule = PriceRule::tryFrom($this->thresholdRule);
        $value = match ($rule) {
            PriceRule::Percent => $this->thresholdCut,
            PriceRule::Amount => $this->thresholdAmount,
            default => '',
        };
        $number = (float) str_replace([' ', ','], ['', '.'], trim($value));
        try {
            Dashboard::prices()->setThreshold(
                $this->thresholdId,
                $rule?->value,
                trim($value) === '' ? null : (int) round($rule === PriceRule::Amount ? $number * 100 : $number),
            );
        } catch (ValidationError $e) {
            $this->addError('threshold', $e->getMessage());

            return;
        }
        $this->thresholdId = null;
        $this->refreshList();
    }

    public function openBought(int $itemId): void
    {
        $item = $this->item($itemId);
        if ($item === null) {
            return;
        }
        $this->boughtId = $itemId;
        $this->boughtDate = Dashboard::today();
        $this->boughtPrice = PriceText::moneyInput($item['best']);
        $this->resetErrorBag();
    }

    public function closeBought(): void
    {
        $this->boughtId = null;
    }

    /**
     * Marks the game or DLC as bought: status "to play", purchase date and price.
     */
    public function saveBought(): void
    {
        $item = $this->boughtId !== null ? $this->item($this->boughtId) : null;
        if ($item === null) {
            return;
        }
        $patch = ['purchaseDate' => $this->boughtDate, 'purchasePrice' => $this->boughtPrice];
        try {
            if ($item['dlcId'] !== null) {
                Dashboard::dlcs()->update($item['dlcId'], $patch + ['status' => DlcStatus::ToPlay->value]);
            } else {
                Dashboard::games()->update($item['gameId'], $patch + ['status' => Status::ToPlay->value]);
            }
        } catch (ValidationError $e) {
            $this->addError('bought', $e->getMessage());

            return;
        }
        $this->boughtId = null;
        $this->refreshList();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function item(int $itemId): ?array
    {
        foreach ($this->items as $item) {
            if ($item['id'] === $itemId) {
                return $item;
            }
        }

        return null;
    }

    private function order(): PriceSort
    {
        return PriceSort::tryFrom($this->sort) ?? PriceSort::Standard;
    }

    /**
     * Runs a call that reaches the outside price sources and turns their failure into a message.
     */
    private function outside(\Closure $call): void
    {
        try {
            $call();
        } catch (PriceSourceUnavailable $e) {
            $this->error = __('The price source did not answer: :message', ['message' => $e->getMessage()]);
        }
        $this->refreshList();
    }

    private function refreshList(): void
    {
        unset($this->items, $this->visible, $this->settings);
    }
}; ?>

@php
$order = PriceSort::tryFrom($sort) ?? PriceSort::Standard;
$all = $this->items;
$rows = $this->visible;
$settings = $this->settings;
$configured = $this->board->configured();
$deals = count(array_filter($all, fn (array $item) => $item['deal']));
$pending = count(array_filter($all, fn (array $item) => $item['match'] === MatchState::Pending->value));
$shops = $this->board->shopNames();
$enebaOn = $this->board->enebaEnabled();
$enebaWaiting = $enebaOn ? count(array_filter($all, fn (array $item) => $item['enebaCheckedAt'] === null)) : 0;
$arrow = fn (PriceSort $key, bool $reversed = false) => $order === $key
    ? (($desc xor $reversed) ? ' ↓' : ' ↑')
    : '';
$thresholdItem = $thresholdId !== null ? $this->item($thresholdId) : null;
$boughtItem = $boughtId !== null ? $this->item($boughtId) : null;
@endphp

<section class="w-full space-y-4 lg:space-y-5">
    <x-ui.page-header :title="__('Prices')">
        <x-ui.pill :href="route('prices.shops')" variant="outline" :icon="null">{{ __('Shops') }}</x-ui.pill>
        <x-ui.pill :icon="null" wire:click="check" wire:loading.attr="disabled" wire:target="check" :disabled="! $configured" class="disabled:cursor-not-allowed disabled:opacity-45">
            <span wire:loading.remove wire:target="check">{{ __('Check now') }}</span>
            <span wire:loading wire:target="check">{{ __('Checking…') }}</span>
        </x-ui.pill>
    </x-ui.page-header>

    <p class="text-[14px] text-muted lg:text-[15px]">
        {{ __('Prices of games and DLC with the "To buy" status, in the chosen PC shops. Data: IsThereAnyDeal.') }}
        <span class="whitespace-nowrap">{{ $settings['lastCheckAt'] ? __('Checked :when', ['when' => PriceText::when($settings['lastCheckAt'], '')]) : __('Not checked yet') }} · {{ PriceText::interval($settings) }}.</span>
    </p>

    <div wire:loading.flex wire:target="check" role="status" class="items-center gap-3 rounded-[14px] bg-gold-light px-4 py-3 text-[14px] font-medium text-gold-dark">
        <span class="size-4 shrink-0 animate-spin rounded-full border-2 border-gold-dark border-t-transparent"></span>
        {{ __('Checking the prices in the shops. This can take a minute or two — keep the page open.') }}
    </div>

    @if ($error)
    <div role="alert" class="rounded-[14px] bg-today px-4 py-3 text-[14px] text-today-ink">{{ $error }}</div>
    @endif

    @unless ($configured)
    <div class="rounded-[14px] bg-gold-light px-4 py-3 text-gold-dark">
        <p class="text-[15px] font-semibold">{{ __('The IsThereAnyDeal key is missing') }}</p>
        <p class="text-[14px]">{{ __('Register the app at isthereanydeal.com/apps/my/ and put the API key into the .env file as ITAD_API_KEY.') }}</p>
    </div>
    @endunless

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-ui.stat :label="__('Deals')" :value="$deals" :hint="__('below your threshold now')" :tone="$deals > 0 ? 'forest' : 'ink'" />
        <x-ui.stat :label="__('Watched')" :value="count($all)" :hint="__('games and DLC to buy')" />
        <a href="{{ route('prices.shops') }}#matching" wire:navigate class="block">
            <x-ui.stat class="h-full" :label="__('To match')" :value="$pending" :hint="$pending > 0 ? __('choose by hand') : __('everything matched')" :tone="$pending > 0 ? 'gold' : 'ink'" />
        </a>
        <a href="{{ route('prices.shops') }}" wire:navigate class="block">
            <x-ui.stat class="h-full" :label="__('Shops')" :value="count($shops)" :hint="__('manage the shops')" />
        </a>
    </div>

    <p class="text-[13px] text-muted">
        {{ __('Checked shops') }}: <span class="font-semibold text-ink-soft">{{ $shops !== [] ? implode(', ', $shops) : '—' }}</span>
        @if ($enebaWaiting > 0)
        <span class="block">{{ trans_choice('Eneba: :count item waits in the queue (10 every 15 min)|Eneba: :count items wait in the queue (10 every 15 min)', $enebaWaiting) }}</span>
        @endif
    </p>

    @if ($all !== [])
    <div class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
        <div class="lg:w-[360px]">
            <x-ui.search-input wire:model.live.debounce.250ms="query" :placeholder="__('Search for a game, DLC or shop…')" :label="__('Search the price list')" />
        </div>
        <div class="flex items-center gap-2">
            <label for="price-sort" class="sr-only">{{ __('Sort') }}</label>
            <select id="price-sort" wire:model.live="sort" class="h-11 min-w-0 flex-1 rounded-xl border border-field bg-surface px-3 text-[15px] text-ink focus:border-ink focus:outline-none focus:ring-1 focus:ring-ink lg:flex-none">
                @foreach (PriceSort::cases() as $case)
                <option value="{{ $case->value }}">{{ $case->label() }}</option>
                @endforeach
            </select>
            @if ($order !== PriceSort::Standard)
            <button type="button" wire:click="sortBy('{{ $order->value }}')" aria-label="{{ __('Reverse the order') }}" class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-field bg-surface text-ink">
                @if ($desc xor $order === PriceSort::Cut)<x-icon.chevron-down class="size-5" />@else<x-icon.chevron-up class="size-5" />@endif
            </button>
            @endif
        </div>
    </div>
    @endif

    @if ($rows === [] && $query !== '')
    <x-ui.card class="px-4 py-8 text-center text-[15px] text-muted">{{ __('Nothing matches ":query".', ['query' => $query]) }}</x-ui.card>
    @elseif ($rows === [])
    <x-ui.card class="px-4 py-8 text-center text-[15px] text-muted">
        {{ $settings['lastCheckAt'] ? __('You have no games or DLC in "To buy".') : __('Use "Check now" to fetch the prices of the games and DLC from "To buy".') }}
    </x-ui.card>
    @else
    <x-ui.card>
        <div class="hidden border-b border-line px-5 py-3 text-[12px] font-semibold uppercase tracking-[0.06em] text-muted lg:grid lg:grid-cols-[minmax(0,2.3fr)_minmax(0,1fr)_minmax(0,1.3fr)_minmax(0,1.1fr)_minmax(0,0.9fr)_minmax(0,1.6fr)] lg:gap-x-4">
            <button type="button" wire:click="sortBy('{{ PriceSort::Title->value }}')" class="text-left uppercase tracking-[0.06em]">{{ __('Game') }}{{ $arrow(PriceSort::Title) }}</button>
            <span>
                <button type="button" wire:click="sortBy('{{ PriceSort::Price->value }}')" aria-label="{{ __('By price') }}" class="uppercase tracking-[0.06em]">{{ __('Best price') }}{{ $arrow(PriceSort::Price) }}</button>
                <button type="button" wire:click="sortBy('{{ PriceSort::Cut->value }}')" aria-label="{{ __('By discount') }}" class="uppercase tracking-[0.06em]">{{ __('discount') }}{{ $arrow(PriceSort::Cut, true) }}</button>
            </span>
            <span>{{ __('Shop') }}</span>
            <span>{{ __('Your threshold') }}</span>
            <button type="button" wire:click="sortBy('{{ PriceSort::Low->value }}')" class="text-left uppercase tracking-[0.06em]">{{ __('History low') }}{{ $arrow(PriceSort::Low) }}</button>
            <span class="sr-only">{{ __('Deal and actions') }}</span>
        </div>
        <ul>
            @foreach ($rows as $item)
            <x-games.prices.row :item="$item" :open="in_array($item['id'], $opened, true)" :eneba-waiting="$enebaOn && $item['enebaCheckedAt'] === null" />
            @endforeach
        </ul>
    </x-ui.card>
    @endif

    @if ($thresholdItem)
    <x-ui.sheet :title="__('Deal threshold: :title', ['title' => $thresholdItem['title']])" close="closeThreshold">
        <form id="threshold-form" wire:submit="saveThreshold" class="space-y-1">
            <div role="radiogroup" aria-label="{{ __('Deal threshold') }}" class="divide-y divide-divider">
                @foreach ([
                    '' => __('Default (:rule)', ['rule' => PriceText::defaultRule($settings)]),
                    PriceRule::Percent->value => __('Discount of at least'),
                    PriceRule::HistoryLow->value => __('Lowest price in history'),
                    PriceRule::Amount->value => __('Fixed amount'),
                ] as $value => $label)
                <div class="flex min-h-[52px] flex-wrap items-center gap-x-3 py-1.5">
                    <label class="flex min-h-11 flex-1 cursor-pointer items-center gap-3 text-[15px] font-medium text-ink">
                        <input type="radio" wire:model.live="thresholdRule" value="{{ $value }}" class="size-5 accent-terracotta" />
                        {{ $label }}
                    </label>
                    @if ($value === PriceRule::Percent->value && $thresholdRule === $value)
                    <span class="flex items-center gap-1.5 text-[15px] text-ink">
                        <x-ui.text-input type="number" min="1" max="99" wire:model="thresholdCut" aria-label="{{ __('Discount in percent') }}" class="w-20 bg-field-bg text-right" />%
                    </span>
                    @endif
                </div>
                @endforeach
            </div>
            @if ($thresholdRule === PriceRule::Amount->value)
            <div class="pt-2">
                <label for="threshold-amount" class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.09em] text-muted">{{ __('I will buy when the price drops to') }}</label>
                <div class="flex items-center gap-2 text-[15px] text-ink">
                    <x-ui.text-input id="threshold-amount" inputmode="decimal" wire:model="thresholdAmount" placeholder="0,00" class="w-full bg-field-bg" autofocus /> zł
                </div>
            </div>
            @endif
            <x-ui.field-error name="threshold" />
        </form>

        <x-slot:footer>
            <div class="grid grid-cols-2 gap-2">
                <x-ui.button variant="outline" wire:click="closeThreshold">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="threshold-form" wire:loading.attr="disabled" wire:target="saveThreshold">{{ __('Save') }}</x-ui.button>
            </div>
        </x-slot:footer>
    </x-ui.sheet>
    @endif

    @if ($boughtItem)
    <x-ui.sheet :title="__('Bought: :title', ['title' => $boughtItem['title']])" close="closeBought">
        <form id="bought-form" wire:submit="saveBought" class="space-y-4">
            <p class="text-[14px] text-muted">{{ __('The status changes to "To play". The price goes to the spending on games.') }}</p>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="bought-date" class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.09em] text-muted">{{ __('Purchase date') }}</label>
                    <x-ui.text-input id="bought-date" type="date" wire:model="boughtDate" class="w-full bg-field-bg" />
                </div>
                <div>
                    <label for="bought-price" class="mb-1.5 block text-[11px] font-semibold uppercase tracking-[0.09em] text-muted">{{ __('Purchase price') }}</label>
                    <x-ui.text-input id="bought-price" inputmode="decimal" wire:model="boughtPrice" placeholder="0,00" class="w-full bg-field-bg" autofocus />
                </div>
            </div>
            <x-ui.field-error name="bought" />
        </form>

        <x-slot:footer>
            <div class="grid grid-cols-2 gap-2">
                <x-ui.button variant="outline" wire:click="closeBought">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" form="bought-form" wire:loading.attr="disabled" wire:target="saveBought">{{ __('Bought') }}</x-ui.button>
            </div>
        </x-slot:footer>
    </x-ui.sheet>
    @endif
</section>
