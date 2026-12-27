{{--
    Status tabs (in the saved order, with the order editor at the end) and the "show only" filters.
    Lives inside the Alpine scope of the games page.
--}}
@php
$chip = 'inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border px-3.5 text-[14px] font-medium whitespace-nowrap transition-colors';
@endphp
<div class="flex flex-col gap-3">
    <div role="tablist" aria-label="{{ __('Status') }}" class="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:flex-wrap lg:overflow-visible lg:px-0">
        <template x-for="id in tabs" x-bind:key="id">
            <button type="button" role="tab" x-on:click="setTab(id)" x-bind:aria-selected="tab === id" class="{{ $chip }}" x-bind:class="tab === id ? 'bg-ink border-ink text-surface' : 'border-field bg-surface text-ink'">
                <span x-text="tabLabel(id)"></span><span class="font-normal opacity-75" x-text="tabCount(id)"></span>
            </button>
        </template>
        <button type="button" x-on:click="openOrder()" aria-label="{{ __('Status order') }}" title="{{ __('Status order') }}" class="inline-flex size-9 shrink-0 items-center justify-center rounded-full border border-field bg-surface text-ink-soft">
            <x-icon.pencil class="size-4" />
        </button>
    </div>
    <div class="-mx-4 flex items-center gap-2 overflow-x-auto px-4 lg:mx-0 lg:flex-wrap lg:overflow-visible lg:px-0">
        <span class="mr-1 shrink-0 text-[13px] text-muted">{{ __('Show only:') }}</span>
        <template x-for="filter in filters" x-bind:key="filter.id">
            <button type="button" x-on:click="toggleFilter(filter.id)" x-bind:aria-pressed="active.includes(filter.id)" class="{{ $chip }}" x-bind:class="active.includes(filter.id) ? 'bg-sage border-sage text-white' : 'border-field bg-surface text-ink'">
                <span x-text="filter.label"></span><span class="font-normal opacity-75" x-text="filterCount(filter.id)"></span>
            </button>
        </template>
    </div>
</div>
