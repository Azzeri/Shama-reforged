@props(['rec'])

{{--
    A recommended game: remote cover (opens the gallery), facts, why it is here, the description and
    the two decisions. The recommendations page hides the card as soon as a decision is tapped.
--}}
@php($shots = count($rec['screenshots'] ?? []))
<article {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-1.5']) }} data-rec="{{ $rec['igdbId'] }}" x-bind:hidden="gone['{{ $rec['igdbId'] }}']">
    <button type="button" wire:click="open({{ $rec['igdbId'] }})" title="{{ __('Screenshots and trailer') }}" class="flex flex-col gap-2 text-left">
        <span class="relative block aspect-[3/4] w-full overflow-hidden rounded-[14px] bg-sand">
            @if ($rec['cover'] ?? null)
            <img src="{{ $rec['cover'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="absolute inset-0 size-full object-cover">
            @else
            <span class="absolute inset-x-3 bottom-3 font-fraunces text-[16px] font-semibold leading-tight text-ink">{{ $rec['title'] }}</span>
            @endif
            @if ($rec['upcoming'] ?? false)
            <x-ui.badge tone="watch" class="absolute left-2 top-2">{{ __('Upcoming game') }}</x-ui.badge>
            @endif
            @if ($shots > 0)
            <span class="absolute bottom-2 left-2 inline-flex items-center rounded-full bg-surface px-[9px] py-[3px] text-[12px] font-semibold text-ink-soft">
                @if ($rec['trailer'] ?? null)<span aria-hidden="true" class="mr-1">▶</span>@endif{{ trans_choice(':count screenshot|:count screenshots', $shots) }}
            </span>
            @endif
        </span>
        <span class="text-[15px] font-semibold leading-snug text-ink">{{ $rec['title'] }}</span>
    </button>
    <x-games.recommendations.meta :rec="$rec" class="text-[13px] leading-snug text-muted" />
    @if (($rec['genres'] ?? []) !== [])
    <span class="text-[13px] leading-snug text-muted">{{ implode(', ', array_slice($rec['genres'], 0, 4)) }}</span>
    @endif
    @if ($rec['reason'] ?? '')
    <span class="text-[13px] font-medium leading-snug text-forest">{{ $rec['reason'] }}</span>
    @endif
    @if ($rec['summary'] ?? null)
    <button type="button" lang="en" x-data="{ open: false }" x-on:click="open = ! open" x-bind:aria-expanded="open" x-bind:title="open ? @js(__('Collapse the description')) : @js(__('Expand the description'))" class="text-left text-[13px] leading-relaxed text-ink-soft" x-bind:class="open ? '' : 'line-clamp-3'">{{ $rec['summary'] }}</button>
    @endif
    <x-games.recommendations.mark :rec="$rec" class="mt-auto pt-1.5" />
</article>
