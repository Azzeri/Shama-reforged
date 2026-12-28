@props(['rec', 'then' => null])

{{--
    The two decisions about a recommended game, each one tap: into the library as "to check" or
    dismissed. The buttons call mark() and skip() of the recommendations page (resources/js/decisions.js),
    which hides the card at once; $then is an Alpine expression run before a choice is sent (e.g.
    closing the sheet the buttons are in). Styled like the films control: one filled main action, a quiet dismissal
    (under it on a narrow card, beside it where there is room).
--}}
@php($before = $then ? $then . '; ' : '')
<div {{ $attributes->merge(['class' => '@container']) }} data-mark data-ref="{{ $rec['igdbId'] }}" data-title="{{ $rec['title'] }}">
    <div class="flex flex-col gap-x-2 @[240px]:flex-row @[240px]:items-center">
        <button type="button" x-on:click="{{ $before }}mark($el)" aria-label="{{ __('To check') }}: {{ $rec['title'] }}" class="flex h-10 min-w-0 items-center justify-center rounded-[12px] bg-terracotta px-2 text-[14px] font-semibold whitespace-nowrap text-white transition-colors hover:bg-terracotta-dark @[240px]:flex-1">{{ __('To check') }}</button>
        <button type="button" x-on:click="{{ $before }}skip($el)" aria-label="{{ __('Dismiss') }}: {{ $rec['title'] }}" class="h-9 shrink-0 self-end px-1.5 text-[13px] font-medium whitespace-nowrap text-muted hover:text-ink @[240px]:h-10 @[240px]:self-auto">{{ __('Dismiss') }}</button>
    </div>
</div>
