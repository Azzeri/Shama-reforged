@props(['ref', 'title', 'then' => null])

{{--
    The decisions about a suggested title, each one tap: who wants to watch it, who has seen it,
    "to check" and dismissing. The buttons call mark() and skip() of the recommendations page,
    which hides the card at once; $then is an Alpine expression run after a choice (e.g. closing
    the panel the buttons are in). Wide enough, the buttons spell the names out; narrow, they
    show the initials.
--}}
@use('App\Movies\Shelf')
@php
$rows = [
    ['label' => __('Want it'), 'icon' => 'eye', 'shelves' => Shelf::wanted()],
    ['label' => __('Seen it'), 'icon' => 'check', 'shelves' => Shelf::behind()],
];
$after = $then ? '; ' . $then : '';
$quiet = 'h-10 text-[13px] whitespace-nowrap';
@endphp
<div {{ $attributes->merge(['class' => '@container']) }} data-mark data-ref="{{ $ref }}" data-title="{{ $title }}">
    <div class="grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-2 gap-y-1.5">
        @foreach ($rows as $row)
        <span class="flex items-center gap-1 text-[12px] font-semibold leading-none text-muted @[320px]:text-[13px]">
            <x-dynamic-component :component="'icon.' . $row['icon']" class="hidden size-3.5 @[180px]:block" />{{ $row['label'] }}
        </span>
        <div role="group" aria-label="{{ $row['label'] }}" class="grid grid-cols-3 overflow-hidden rounded-[12px] border border-field bg-surface">
            @foreach ($row['shelves'] as $shelf)
            @php($viewer = $shelf->viewer())
            <button
                type="button"
                x-on:click="mark($el, '{{ $shelf->value }}'){{ $after }}"
                title="{{ $shelf->label() }}"
                aria-label="{{ $shelf->label() }}: {{ $title }}"
                @class([
                    'flex h-10 min-w-0 items-center justify-center gap-1 border-l px-1 text-[13px] font-semibold transition-colors first:border-l-0',
                    'border-terracotta bg-terracotta text-white hover:bg-terracotta-dark' => $shelf === Shelf::WantTogether,
                    'border-field text-ink hover:bg-selected active:bg-selected' => $shelf !== Shelf::WantTogether,
                ])>
                @if ($viewer === null)
                <x-icon.users class="size-[18px]" /><span class="hidden @[320px]:inline">{{ __('Together') }}</span>
                @else
                <span class="@[320px]:hidden">{{ $viewer->initial() }}</span><span class="hidden truncate @[320px]:inline">{{ $viewer->label() }}</span>
                @endif
            </button>
            @endforeach
        </div>
        @endforeach
    </div>
    <div class="flex items-center justify-between gap-2">
        <button type="button" x-on:click="mark($el, '{{ Shelf::ToCheck->value }}'){{ $after }}" aria-label="{{ Shelf::ToCheck->label() }}: {{ $title }}" class="{{ $quiet }} font-semibold text-ink-soft hover:text-ink">{{ Shelf::ToCheck->label() }}</button>
        <button type="button" x-on:click="skip($el){{ $after }}" aria-label="{{ __('Dismiss') }}: {{ $title }}" class="{{ $quiet }} font-medium text-muted hover:text-ink">{{ __('Dismiss') }}</button>
    </div>
</div>
