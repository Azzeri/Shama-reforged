@props(['item', 'unavailable' => false])

{{--
    A watched item that has to be matched by hand: its candidates to choose from, "not available"
    and "search again". With $unavailable it is an item already marked as missing in the shops.
--}}
@php $count = count($item['candidates']); @endphp
<li wire:key="match-{{ $item['id'] }}" data-match-item class="flex flex-col gap-2 border-t border-divider px-3.5 py-3 first:border-t-0 lg:flex-row lg:items-center lg:gap-3 lg:px-5">
    <div class="flex min-w-0 flex-1 items-start gap-2.5">
        <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-field' => $unavailable, 'bg-gold' => ! $unavailable])></span>
        <span class="min-w-0">
            <span class="text-[15px] font-semibold text-ink">{{ $item['title'] }}</span>
            @if ($item['gameTitle'])
            <span class="text-[14px] text-muted">· DLC {{ $item['gameTitle'] }}</span>
            @endif
            <span class="block text-[13px] text-muted">
                @if ($unavailable)
                {{ __('Marked as not available in the shops') }}
                @elseif ($count === 0)
                {{ __('Not in the shops – you can mark it as not available') }}
                @else
                {{ trans_choice(':count candidate – choose the right one|:count candidates – choose the right one', $count) }}
                @endif
            </span>
        </span>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @if (! $unavailable && $count > 0)
        <select wire:model="picks.{{ $item['id'] }}" aria-label="{{ __('Candidates for :title', ['title' => $item['title']]) }}" class="h-10 min-w-0 flex-1 rounded-xl border border-field bg-surface px-3 text-[14px] text-ink focus:border-ink focus:outline-none focus:ring-1 focus:ring-ink lg:w-[300px] lg:flex-none">
            @foreach ($item['candidates'] as $candidate)
            <option value="{{ $candidate['id'] }}">{{ $candidate['title'] }}</option>
            @endforeach
        </select>
        <button type="button" wire:click="choose({{ $item['id'] }})" wire:loading.attr="disabled" class="inline-flex h-10 shrink-0 items-center rounded-full bg-terracotta px-3.5 text-[14px] font-semibold text-white disabled:opacity-45">{{ __('Choose') }}</button>
        @endif
        @unless ($unavailable)
        <button type="button" wire:click="markUnavailable({{ $item['id'] }})" wire:loading.attr="disabled" class="inline-flex h-10 shrink-0 items-center rounded-full border border-field bg-surface px-3.5 text-[14px] font-semibold text-ink disabled:opacity-45">{{ __('Not available') }}</button>
        @endunless
        <button type="button" wire:click="rematch({{ $item['id'] }})" wire:loading.attr="disabled" class="inline-flex h-10 shrink-0 items-center rounded-full border border-field bg-surface px-3.5 text-[14px] font-semibold text-ink disabled:opacity-45">
            <span wire:loading.remove wire:target="rematch({{ $item['id'] }})">{{ __('Search again') }}</span>
            <span wire:loading wire:target="rematch({{ $item['id'] }})">{{ __('Searching…') }}</span>
        </button>
    </div>
</li>
