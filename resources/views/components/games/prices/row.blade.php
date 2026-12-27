@props(['item', 'enebaWaiting' => false, 'open' => false])

{{--
    One watched game or DLC on the Prices screen: a stacked card row on the phone, a table row
    (grid, the same columns as the list header) on desktop. The extra offers, bundles and the
    match are folded under "details", rendered only for an opened row to keep the page light.
--}}
@php
use App\Dashboard\PriceScreens\MatchState;
use App\Dashboard\PriceScreens\PriceText;

$match = MatchState::tryFrom((string) $item['match']);
$matched = in_array($match, [MatchState::Auto, MatchState::Manual], true);
$more = max(0, count($item['offers']) - 1);
$distance = $item['deal'] ? null : PriceText::distance($item);
$bundle = $item['bundles'][0] ?? null;
@endphp
<li
    wire:key="price-item-{{ $item['id'] }}"
    data-price-item
    @class(['border-t border-divider px-3.5 py-3 first:border-t-0 lg:px-5', 'bg-sage-light/50' => $item['deal']])>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 lg:grid lg:grid-cols-[minmax(0,2.3fr)_minmax(0,1fr)_minmax(0,1.3fr)_minmax(0,1.1fr)_minmax(0,0.9fr)_minmax(0,1.6fr)] lg:gap-x-4">
        <div class="flex min-w-0 flex-1 basis-[55%] items-center gap-3">
            <a href="{{ route('games.show', $item['gameId']) }}" wire:navigate tabindex="-1" aria-hidden="true" class="w-10 shrink-0">
                @if ($item['cover'])
                <x-games.cover :image="$item['cover']" :title="$item['title']" class="!rounded-[8px]" />
                @else
                <span class="block aspect-[3/4] rounded-[8px] bg-sand"></span>
                @endif
            </a>
            <div class="min-w-0">
                <a href="{{ route('games.show', $item['gameId']) }}" wire:navigate class="block text-[15px] font-semibold leading-snug text-ink hover:text-terracotta">{{ $item['title'] }}</a>
                @if ($item['gameTitle'])
                <span class="block truncate text-[13px] text-muted">DLC · {{ $item['gameTitle'] }}</span>
                @endif
                @if ($item['waiting'])
                <span class="block text-[13px] text-muted">{{ __('Waits for the previous part') }}</span>
                @endif
            </div>
        </div>

        <div class="shrink-0 text-right lg:text-left">
            @if ($item['best'] !== null)
            <div class="text-[16px] font-bold text-ink">{{ PriceText::money($item['best']) }}</div>
            @if ($item['cut'])
            <div class="text-[13px] font-semibold text-forest">−{{ $item['cut'] }}%</div>
            @else
            <div class="text-[13px] text-muted">{{ __('regular price') }}</div>
            @endif
            @elseif ($match === MatchState::Pending)
            <a href="{{ route('prices.shops') }}#matching" wire:navigate class="text-[14px] font-semibold text-gold-dark underline underline-offset-2">{{ __('to match') }}</a>
            @elseif ($match === MatchState::None)
            <span class="text-[14px] text-muted">{{ __('not in the shops') }}</span>
            @else
            <span class="text-[14px] text-muted">{{ __('no offers') }}</span>
            @endif
        </div>

        <div class="flex min-w-0 basis-full flex-wrap items-center gap-x-3 gap-y-0.5 text-[14px] lg:flex-col lg:items-start">
            @if ($item['shop'] && $item['url'])
            <a href="{{ $item['url'] }}" target="_blank" rel="noreferrer" class="inline-flex min-h-8 items-center gap-1 font-semibold text-terracotta lg:min-h-0">
                {{ $item['shop'] }}<x-icon.arrow-up-right class="size-3.5" />
            </a>
            @elseif ($item['best'] !== null)
            <span class="text-muted">—</span>
            @endif
            @if ($item['voucher'])
            <span class="text-[13px] text-muted">{{ __('code: :code', ['code' => $item['voucher']]) }}</span>
            @endif
            @if ($enebaWaiting)
            <span class="text-[13px] text-muted">{{ __('Eneba: waiting in the queue') }}</span>
            @endif
            @if ($bundle)
            <a href="{{ $bundle['url'] }}" target="_blank" rel="noreferrer" title="{{ collect($item['bundles'])->map(fn ($b) => $b['title'] . ' (' . $b['shop'] . ')')->implode("\n") }}" class="text-[13px] font-medium text-gold-dark underline underline-offset-2">
                {{ __('In a bundle: :shop', ['shop' => $bundle['shop']]) }}@if ($bundle['price'] !== null) {{ __('from :price', ['price' => PriceText::money((float) $bundle['price'])]) }}@endif
                @if (count($item['bundles']) > 1) +{{ count($item['bundles']) - 1 }} @endif
            </a>
            @endif
            @if ($matched)
            <button type="button" wire:click="toggleDetails({{ $item['id'] }})" aria-expanded="{{ $open ? 'true' : 'false' }}" class="inline-flex min-h-8 items-center text-[13px] font-semibold text-ink-soft underline underline-offset-2 lg:min-h-0">
                @if ($open)
                {{ __('Collapse') }}
                @else
                {{ $more > 0 ? trans_choice('+:count shop|+:count shops', $more) : __('Details') }}
                @endif
            </button>
            @endif
        </div>

        <div class="min-w-0 flex-1 basis-[55%] text-[14px]">
            <span class="text-muted lg:hidden">{{ __('Threshold') }}:</span>
            <button type="button" wire:click="openThreshold({{ $item['id'] }})" class="inline-flex min-h-8 items-center font-semibold text-terracotta lg:min-h-0" aria-label="{{ __('Deal threshold: :title', ['title' => $item['title']]) }}">{{ PriceText::threshold($item) }}</button>
        </div>

        <div class="shrink-0 text-right text-[14px] text-ink lg:text-left">
            <span class="text-muted lg:hidden">{{ __('Lowest') }}:</span>
            {{ $item['historyLow'] !== null ? PriceText::money($item['historyLow']) : '—' }}
        </div>

        <div class="flex basis-full items-center justify-between gap-2 lg:justify-end">
            @if ($item['deal'])
            <x-ui.badge tone="done" data-deal>{{ __('Deal') }}</x-ui.badge>
            @else
            <span class="text-[13px] text-muted lg:text-right">{{ $distance }}</span>
            @endif
            <button type="button" wire:click="openBought({{ $item['id'] }})" class="inline-flex h-10 shrink-0 items-center rounded-full border border-field bg-surface px-3.5 text-[14px] font-semibold text-ink lg:h-9">{{ __('Bought') }}</button>
        </div>
    </div>

    @if ($matched && $open)
    <div data-price-details class="mt-2 space-y-2 rounded-[14px] bg-sand/60 px-3 py-2.5 text-[14px] lg:ml-[52px]">
        @if ($more > 0)
        <ul class="space-y-1">
            @foreach (array_slice($item['offers'], 1) as $offer)
            <li class="flex flex-wrap items-baseline gap-x-2">
                <span class="w-24 shrink-0 font-semibold text-ink">{{ PriceText::money((float) $offer['price']) }}</span>
                <span class="w-12 shrink-0 text-[13px] font-semibold text-forest">@if ($offer['cut'])−{{ $offer['cut'] }}%@endif</span>
                <a href="{{ $offer['url'] }}" target="_blank" rel="noreferrer" class="font-medium text-terracotta">{{ $offer['shop'] }}</a>
                @if ($offer['voucher'] ?? null)
                <span class="text-[13px] text-muted">· {{ __('code: :code', ['code' => $offer['voucher']]) }}</span>
                @endif
            </li>
            @endforeach
        </ul>
        @endif
        @if ($item['bundles'] !== [])
        <div>
            <x-ui.section-label>{{ __('Bundles') }}</x-ui.section-label>
            <ul class="mt-1 space-y-1">
                @foreach ($item['bundles'] as $entry)
                <li>
                    <a href="{{ $entry['url'] }}" target="_blank" rel="noreferrer" class="font-medium text-terracotta">{{ $entry['title'] }}</a>
                    <span class="text-[13px] text-muted">
                        · {{ $entry['shop'] }}@if ($entry['price'] !== null) · {{ __('from :price', ['price' => PriceText::money((float) $entry['price'])]) }}@endif
                        @if ($entry['expiry'] ?? null) · {{ __('until :date', ['date' => \Illuminate\Support\Carbon::parse($entry['expiry'])->locale(app()->getLocale())->translatedFormat('j M')]) }}@endif
                    </span>
                </li>
                @endforeach
            </ul>
        </div>
        @endif
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-[13px] text-muted">
            <span>{{ __('Matched in the price source as: :title', ['title' => $item['itadTitle'] ?? '—']) }}</span>
            <button type="button" wire:click="rematch({{ $item['id'] }})" wire:loading.attr="disabled" wire:target="rematch({{ $item['id'] }})" class="inline-flex min-h-8 items-center font-semibold text-terracotta disabled:opacity-45">
                <span wire:loading.remove wire:target="rematch({{ $item['id'] }})">{{ __('Match again') }}</span>
                <span wire:loading wire:target="rematch({{ $item['id'] }})">{{ __('Searching…') }}</span>
            </button>
        </div>
    </div>
    @endif
</li>
