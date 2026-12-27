{{--
    Bar for editing many games at once: every change goes straight to all the selected games.
    Lives inside the Alpine scope of the games page; shown while selecting.
--}}
@php
$small = 'inline-flex h-9 items-center rounded-full border border-field bg-surface px-3 text-[13px] font-medium text-ink whitespace-nowrap disabled:opacity-45 disabled:cursor-not-allowed';
$link = 'text-[14px] font-semibold text-terracotta whitespace-nowrap';
@endphp
<div
    role="region"
    aria-label="{{ __('Editing the selected games') }}"
    class="fixed inset-x-0 bottom-0 z-50 border-t border-nav-line bg-surface px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] shadow-[0_-8px_24px_rgba(31,27,22,0.12)] lg:left-[304px] lg:px-8">
    <div class="mx-auto flex max-w-xl flex-col gap-2.5 lg:mx-0 lg:max-w-none">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <strong class="text-[15px] font-semibold text-ink" x-text="t.selected.replace(':count', picked.length)"></strong>
            <button type="button" class="{{ $link }}" x-on:click="toggleVisible()" x-text="allVisiblePicked ? t.deselectVisible : t.selectVisible.replace(':count', shown.length)"></button>
            <button type="button" class="{{ $link }}" x-show="picked.length > 0" x-on:click="picked = []">{{ __('Clear') }}</button>
            <span class="text-[13px] text-muted" aria-live="polite" x-text="busy ? @js(__('Saving…')) : note"></span>
            <button type="button" x-on:click="togglePicking()" class="ml-auto inline-flex h-10 items-center rounded-full bg-terracotta px-4 text-[14px] font-semibold text-white hover:bg-terracotta-dark">{{ __('Done') }}</button>
        </div>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2" x-bind:aria-disabled="! picked.length || busy">
            <label class="flex items-center gap-1.5">
                <span class="text-[13px] text-muted">{{ __('Status') }}</span>
                <select
                    x-bind:disabled="! picked.length || busy"
                    x-on:change="$event.target.value && apply(fields.status, $event.target.value, statuses[$event.target.value].label); $event.target.value = ''"
                    class="h-9 rounded-full border border-field bg-surface px-3 text-[13px] font-medium text-ink disabled:opacity-45">
                    <option value="">{{ __('Change to…') }}</option>
                    <template x-for="(status, id) in statuses" x-bind:key="id">
                        <option x-bind:value="id" x-text="status.label"></option>
                    </template>
                </select>
            </label>
            <span class="flex items-center gap-1.5" x-bind:title="chosenWithPriority < chosen.length ? @js(__('Priority applies only to games To play, To check and To buy')) : null">
                <span class="text-[13px] text-muted">{{ __('Priority') }}</span>
                <span role="group" aria-label="{{ __('Priority') }}" class="flex gap-1">
                    <template x-for="(label, id) in priorities" x-bind:key="id">
                        <button type="button" class="{{ $small }}" x-bind:disabled="! chosenWithPriority || busy" x-on:click="apply(fields.priority, id, label)" x-text="label"></button>
                    </template>
                </span>
            </span>
            <span class="flex items-center gap-1.5">
                <span class="text-[13px] text-muted" x-text="t.coop"></span>
                <button type="button" class="{{ $small }}" x-bind:disabled="! picked.length || busy" x-on:click="applyFlag(fields.coop, t.coop, true)">{{ __('+ add') }}</button>
                <button type="button" class="{{ $small }}" x-bind:disabled="! picked.length || busy" x-on:click="applyFlag(fields.coop, t.coop, false)">{{ __('− remove') }}</button>
            </span>
            <span class="flex items-center gap-1.5">
                <span class="text-[13px] text-muted" x-text="t.weak"></span>
                <button type="button" class="{{ $small }}" x-bind:disabled="! picked.length || busy" x-on:click="applyFlag(fields.weak, t.weak, true)">{{ __('+ add') }}</button>
                <button type="button" class="{{ $small }}" x-bind:disabled="! picked.length || busy" x-on:click="applyFlag(fields.weak, t.weak, false)">{{ __('− remove') }}</button>
            </span>
        </div>
    </div>
</div>
