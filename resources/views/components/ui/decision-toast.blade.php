@props(['openUrl' => null])

{{--
    The notice about the last one-tap decision on a recommendations page (see resources/js/decisions.js),
    floating above the content: what was done, a link to what was added ($openUrl with "__id__" in
    place of the id) and "Undo".
--}}
<template x-if="last">
    <div role="status" aria-live="polite"
        class="fixed inset-x-4 z-40 mx-auto flex max-w-xl items-center gap-1 rounded-2xl bg-ink py-1.5 pl-4 pr-1.5 min-h-[52px] text-[14px] leading-snug text-cream shadow-[0_6px_20px_rgba(31,27,22,0.25)] bottom-[calc(5.5rem+env(safe-area-inset-bottom))] lg:bottom-6 lg:left-[320px]">
        <span class="min-w-0 flex-1" x-text="message(last)"></span>
        @if ($openUrl)
        <a x-show="last.id" x-bind:href="@js($openUrl).replace('__id__', last.id)" wire:navigate class="flex h-10 shrink-0 items-center rounded-xl px-2.5 text-[14px] font-semibold text-cream">{{ __('Open') }}</a>
        @endif
        <button type="button" x-on:click="undo()" class="h-10 shrink-0 rounded-xl px-2.5 text-[14px] font-semibold text-[#F4C7B9] dark:text-terracotta">{{ __('Undo') }}</button>
    </div>
</template>
