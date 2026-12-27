<?php

use App\Dashboard\Dashboard;
use App\Dashboard\Game\ValidationError;
use App\Dashboard\Price\PriceSettings;
use App\Dashboard\Price\PriceSourceUnavailable;
use App\Dashboard\PriceScreens\MatchState;
use App\Dashboard\PriceScreens\PriceRule;
use App\Dashboard\PriceScreens\PriceText;
use App\Dashboard\PriceScreens\ShopSource;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::app')] class extends Component {
    public int $interval = 6;

    public string $rule = '';

    public string $cut = '';

    public bool $skipKeyshops = true;

    public bool $showEditions = false;

    public bool $showAll = false;

    /** @var array<int, string> chosen candidate per item waiting for a manual match */
    public array $picks = [];

    public ?string $error = null;

    public function mount(): void
    {
        $this->fill($this->formValues(Dashboard::priceSettings()->get()));
        if (DB::table('shops')->where('source', ShopSource::Itad->value)->doesntExist()) {
            $this->syncShops();
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function shops(): array
    {
        return Dashboard::prices()->shops();
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function items(): array
    {
        return Dashboard::prices()->list();
    }

    public function updated(string $name, mixed $value): void
    {
        if (in_array($name, ['interval', 'rule', 'cut', 'skipKeyshops', 'showEditions'], true)) {
            $this->save([$name => $value]);
        }
    }

    public function toggleShop(int $id): void
    {
        foreach ($this->shops as $shop) {
            if ($shop['id'] === $id) {
                Dashboard::prices()->setShop($id, ! $shop['enabled']);
            }
        }
        unset($this->shops);
    }

    /**
     * Fetches the current shop list from the price source.
     */
    public function syncShops(): void
    {
        $this->error = null;
        if (! Dashboard::itad()->configured()) {
            $this->error = __('The IsThereAnyDeal key is missing.');

            return;
        }
        $this->outside(fn () => Dashboard::prices()->syncShops());
    }

    public function choose(int $itemId): void
    {
        $item = $this->pending($itemId);
        if ($item === null || $item['candidates'] === []) {
            return;
        }
        $picked = $this->picks[$itemId] ?? $item['candidates'][0]['id'];
        foreach ($item['candidates'] as $candidate) {
            if ($candidate['id'] === $picked) {
                $this->error = null;
                $this->outside(fn () => Dashboard::prices()->choose($itemId, $candidate['id'], $candidate['title']));
                unset($this->picks[$itemId]);
            }
        }
    }

    public function markUnavailable(int $itemId): void
    {
        if ($this->pending($itemId) !== null) {
            Dashboard::prices()->choose($itemId, null, null);
            unset($this->picks[$itemId], $this->items, $this->shops);
        }
    }

    public function rematch(int $itemId): void
    {
        foreach ($this->items as $item) {
            if ($item['id'] === $itemId) {
                $this->error = null;
                $this->outside(fn () => Dashboard::prices()->rematch($itemId));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $patch
     */
    private function save(array $patch): void
    {
        $this->error = null;
        try {
            Dashboard::priceSettings()->update($patch);
        } catch (ValidationError $e) {
            $this->error = $e->getMessage();
        }
        $this->fill($this->formValues(Dashboard::priceSettings()->get()));
        unset($this->shops, $this->items);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function formValues(array $settings): array
    {
        return [
            'interval' => (int) $settings['interval'],
            'rule' => (string) $settings['rule'],
            'cut' => (string) $settings['cut'],
            'skipKeyshops' => (bool) $settings['skipKeyshops'],
            'showEditions' => (bool) $settings['showEditions'],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pending(int $itemId): ?array
    {
        foreach ($this->items as $item) {
            if ($item['id'] === $itemId && $item['match'] === MatchState::Pending->value) {
                return $item;
            }
        }

        return null;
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
        unset($this->shops, $this->items);
    }
}; ?>

@php
$shops = $this->shops;
$active = count(array_filter($shops, fn (array $shop) => $shop['enabled'] && ! $shop['blocked']));
$listed = $showAll ? $shops : array_filter(
    $shops,
    fn (array $shop) => $shop['enabled'] || ! $shop['keyshop'] || $shop['source'] === ShopSource::Eneba->value,
);
$pending = array_filter($this->items, fn (array $item) => $item['match'] === MatchState::Pending->value);
$unavailable = array_filter($this->items, fn (array $item) => $item['match'] === MatchState::None->value);
$next = PriceSettings::slotStart(now()->toDateTimeImmutable(), $interval)->modify("+{$interval} hours");
$frequencies = [3 => __('Every 3 h'), 6 => __('Every 6 h'), 12 => __('Every 12 h'), 24 => __('Once a day')];
$rules = [
    PriceRule::Percent->value => [
        __('Discount of at least :cut%', ['cut' => $cut]),
        __('Counted from the regular price in the given shop'),
    ],
    PriceRule::HistoryLow->value => [
        __('Lowest price in history'),
        __('A deal when the price equals or beats the lowest so far'),
    ],
    PriceRule::Amount->value => [
        __('Amount I enter for the game'),
        __('No default threshold – you set it for every game'),
    ],
];
$mailOn = Dashboard::dealReports()->configured();
@endphp

<section class="w-full space-y-4 lg:space-y-5">
    <x-ui.sub-header :title="__('Shops')" :back-href="route('prices.index')" :back-label="__('Prices')">
        <p class="text-[14px] text-muted lg:text-[15px]">{{ __('Where we check the prices of games and DLC with the "To buy" status and how you are notified.') }}</p>
    </x-ui.sub-header>

    @if ($error)
    <div role="alert" class="rounded-[14px] bg-today px-4 py-3 text-[14px] text-today-ink">{{ $error }}</div>
    @endif

    <div class="space-y-2">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h2 class="font-fraunces text-[20px] font-semibold text-ink">{{ __('Your shops') }}</h2>
            <span class="text-[13px] text-muted">{{ trans_choice(':count enabled|:count enabled', $active) }} · {{ __('prices in PLN, region Poland · data: IsThereAnyDeal') }}</span>
        </div>
        <x-ui.card>
            <div class="hidden border-b border-line py-3 pl-5 pr-[84px] text-[12px] font-semibold uppercase tracking-[0.06em] text-muted lg:grid lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,1.6fr)_minmax(0,0.8fr)] lg:gap-x-4">
                <span>{{ __('Shop') }}</span>
                <span>{{ __('Price source') }}</span>
                <span>{{ __('Last check') }}</span>
                <span title="{{ __('Number of games for which this shop has the best price now') }}">{{ __('Cheapest in') }}</span>
            </div>
            @if ($listed === [])
            <p class="px-4 py-6 text-center text-[14px] text-muted">{{ __('No shops yet. Refresh the shop list.') }}</p>
            @else
            <ul>
                @foreach ($listed as $shop)
                <x-games.prices.shop-row :shop="$shop" />
                @endforeach
            </ul>
            @endif
        </x-ui.card>
        <div class="flex flex-wrap items-center justify-between gap-x-4">
            <button type="button" wire:click="$toggle('showAll')" class="inline-flex min-h-11 items-center text-left text-[14px] font-semibold text-terracotta">
                {{ $showAll ? __('Show only the official shops') : __('Show all (:count), also key shops', ['count' => count($shops)]) }}
            </button>
            <button type="button" wire:click="syncShops" wire:loading.attr="disabled" wire:target="syncShops" class="inline-flex min-h-11 items-center text-[14px] font-semibold text-ink-soft underline underline-offset-2 disabled:opacity-45">
                <span wire:loading.remove wire:target="syncShops">{{ __('Refresh the shop list') }}</span>
                <span wire:loading wire:target="syncShops">{{ __('Refreshing…') }}</span>
            </button>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-2 lg:items-start lg:gap-5">
        <x-ui.card class="space-y-3 p-4 lg:p-5">
            <h2 class="font-fraunces text-[20px] font-semibold text-ink">{{ __('Price checking') }}</h2>
            <div>
                <x-ui.section-label class="mb-1.5">{{ __('How often') }}</x-ui.section-label>
                <x-ui.segmented :options="$frequencies" model="interval" :value="$interval" size="sm" aria-label="{{ __('Frequency') }}" />
            </div>
            <x-ui.toggle wire:model.live="skipKeyshops" :label="__('Skip key shops')" :hint="__('Official sellers only, no key shops (Eneba is switched on separately). Accounts, gifts, random keys and keys from outside PC/Europe are always rejected.')" />
            <x-ui.toggle wire:model.live="showEditions" :label="__('Show extended editions')" :hint="__('E.g. Deluxe, GOTY – by default only the base version')" />
            <p class="text-[13px] text-muted">{{ __('Eneba limits the number of requests, so its prices refresh in batches of 10 games.') }}</p>
            <p class="text-[13px] text-muted">
                {{ __('Next check: :when', ['when' => PriceText::when($next->format('c'), '')]) }}
                ({{ $interval === 24 ? __('fixed hours: every day at midnight') : __('fixed hours: every :hours h from midnight', ['hours' => $interval]) }})
            </p>
        </x-ui.card>

        <x-ui.card class="space-y-3 p-4 lg:p-5">
            <h2 class="font-fraunces text-[20px] font-semibold text-ink">{{ __('Default deal threshold') }}</h2>
            <p class="text-[13px] text-muted">{{ __('For games and DLC in "To buy". Every item can be set separately on the Prices page.') }}</p>
            <div role="radiogroup" aria-label="{{ __('Default deal threshold') }}" class="space-y-2">
                @foreach ($rules as $value => [$label, $description])
                <label @class(['flex cursor-pointer items-start gap-3 rounded-[14px] border px-3 py-2.5', 'border-terracotta bg-today/40' => $rule === $value, 'border-line' => $rule !== $value])>
                    <input type="radio" wire:model.live="rule" value="{{ $value }}" class="mt-0.5 size-5 shrink-0 accent-terracotta" />
                    <span>
                        <span class="block text-[15px] font-semibold text-ink">{{ $label }}</span>
                        <span class="block text-[13px] text-muted">{{ $description }}</span>
                    </span>
                </label>
                @endforeach
            </div>
            @if ($rule === PriceRule::Percent->value)
            <label class="flex items-center gap-2 text-[14px] text-ink">
                {{ __('Discount from') }}
                <x-ui.text-input type="number" min="1" max="99" wire:model.blur="cut" class="w-20 bg-field-bg text-right" />%
            </label>
            @endif
        </x-ui.card>

        <x-ui.card class="space-y-3 p-4 lg:p-5">
            <h2 class="font-fraunces text-[20px] font-semibold text-ink">{{ __('Notifications') }}</h2>
            <div class="flex items-start gap-3">
                <x-ui.badge tone="done" class="mt-0.5">{{ __('on') }}</x-ui.badge>
                <p class="text-[13px] text-muted"><span class="block text-[15px] font-semibold text-ink">{{ __('In the app') }}</span>{{ __('The "Deal" mark on the price list') }}</p>
            </div>
            <div class="flex items-start gap-3">
                <x-ui.badge :tone="$mailOn ? 'done' : 'plain'" class="mt-0.5">{{ $mailOn ? __('on') : __('off') }}</x-ui.badge>
                <p class="text-[13px] text-muted"><span class="block text-[15px] font-semibold text-ink">{{ __('E-mail') }}</span>{{ __('Deal report once a day around 18:00: new, ongoing and ended, by priority. The address is set on the server (.env).') }}</p>
            </div>
        </x-ui.card>
    </div>

    <div id="matching" class="scroll-mt-4 space-y-2">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
            <h2 class="font-fraunces text-[20px] font-semibold text-ink">{{ __('To match by hand') }}</h2>
            <span class="text-[13px] text-muted">{{ __('The game was not found by its title, or several fit') }}</span>
        </div>
        <x-ui.card>
            @if ($pending === [] && $unavailable === [])
            <p class="px-4 py-5 text-[14px] text-muted">{{ __('Everything is matched.') }}</p>
            @else
            <ul>
                @foreach ($pending as $item)
                <x-games.prices.candidate :item="$item" />
                @endforeach
                @foreach ($unavailable as $item)
                <x-games.prices.candidate :item="$item" unavailable />
                @endforeach
            </ul>
            @endif
        </x-ui.card>
    </div>
</section>
