@props(['shop'])

{{-- One shop on the Shops screen: name, price source, last check or error, "cheapest in" count and the switch. --}}
@php
use App\Dashboard\PriceScreens\PriceText;
use App\Dashboard\PriceScreens\ShopSource;

$eneba = $shop['source'] === ShopSource::Eneba->value;
$off = ! $shop['enabled'] || $shop['blocked'];
$failed = ! $off && $shop['lastError'];
$status = match (true) {
    $shop['blocked'] => __('skipped (key shop)'),
    ! $shop['enabled'] => __('disabled'),
    (bool) $shop['lastError'] => $shop['lastError'],
    default => PriceText::when($shop['lastCheckedAt'], __('waits for the first check')),
};
@endphp
<li wire:key="shop-{{ $shop['id'] }}" data-shop class="flex items-center gap-3 border-t border-divider px-3.5 py-2.5 first:border-t-0 lg:px-5">
    <div @class(['min-w-0 flex-1 lg:grid lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,1.6fr)_minmax(0,0.8fr)] lg:items-center lg:gap-x-4', 'opacity-55' => $off])>
        <div class="text-[15px] font-semibold text-ink">
            {{ $shop['name'] }}
            @if ($shop['keyshop'])
            <span class="text-[13px] font-normal text-muted">· {{ $eneba ? __('key marketplace') : __('key shop') }}</span>
            @endif
        </div>
        <div class="hidden text-[13px] text-muted lg:block">{{ $eneba ? __('Page read') : __('Price aggregator') }}</div>
        <div class="flex min-w-0 items-center gap-2 text-[13px]">
            <span @class(['size-2 shrink-0 rounded-full', 'bg-field' => $off, 'bg-gold' => $failed, 'bg-sage' => ! $off && ! $failed])></span>
            <span @class(['min-w-0 break-words', 'text-gold-dark font-medium' => $failed, 'text-muted' => ! $failed])>{{ $status }}</span>
        </div>
        <div class="text-[13px] text-muted lg:text-[14px] lg:text-ink">
            @if (! $off && $shop['bestIn'])
            <span class="lg:hidden">{{ __('Cheapest in') }}:</span> {{ $shop['bestIn'] }}
            @else
            <span class="hidden lg:inline">—</span>
            @endif
        </div>
    </div>
    <label class="flex min-h-11 shrink-0 cursor-pointer items-center">
        <input type="checkbox" role="switch" wire:click="toggleShop({{ $shop['id'] }})" @checked($shop['enabled']) aria-label="{{ $shop['name'] }} – {{ $shop['enabled'] ? __('disable') : __('enable') }}" class="peer sr-only" />
        <span class="relative h-7 w-12 shrink-0 rounded-full bg-field transition-colors peer-checked:bg-sage peer-focus-visible:ring-2 peer-focus-visible:ring-ink after:absolute after:left-0.5 after:top-0.5 after:size-6 after:rounded-full after:bg-surface after:shadow after:transition-transform peer-checked:after:translate-x-5"></span>
    </label>
</li>
