{{--
    The library as a list with a summary of the view and totals per status group.
    Lives inside the Alpine scope of the games page.
--}}
@php
$stat = 'flex flex-col gap-1 rounded-[20px] border border-line bg-surface px-3.5 py-3 lg:px-5 lg:py-4';
$statLabel = 'text-[11px] font-semibold uppercase tracking-[0.09em] text-muted';
$statValue = 'font-fraunces text-[22px] lg:text-[28px] font-semibold leading-tight text-ink';
$statHint = 'text-[13px] text-muted';
$columns = 'lg:grid lg:grid-cols-[minmax(0,34fr)_minmax(0,16fr)_minmax(0,13fr)_minmax(0,13fr)_minmax(0,12fr)_minmax(0,12fr)] lg:gap-x-4';
@endphp
<div class="flex flex-col gap-5">
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div class="{{ $stat }}">
            <span class="{{ $statLabel }}">{{ __('In this view') }}</span>
            <span class="{{ $statValue }}" x-text="stats.total"></span>
            <span class="{{ $statHint }}" x-text="stats.owned"></span>
        </div>
        <div class="{{ $stat }}">
            <span class="{{ $statLabel }}">{{ __('Finished') }}</span>
            <span class="{{ $statValue }} text-forest" x-text="stats.done"></span>
            <span class="{{ $statHint }}" x-text="stats.doneYear"></span>
        </div>
        <div class="{{ $stat }}">
            <span class="{{ $statLabel }}">{{ __('Completions') }}</span>
            <span class="{{ $statValue }}" x-text="stats.medals"></span>
            <span class="{{ $statHint }}" x-text="stats.medalsSplit"></span>
        </div>
        <div class="{{ $stat }}">
            <span class="{{ $statLabel }}">{{ __('My playtime') }}</span>
            <span class="{{ $statValue }}" x-text="stats.hours"></span>
            <span class="{{ $statHint }}">{{ __('only games with playtime entered') }}</span>
        </div>
        <div class="{{ $stat }} col-span-2 lg:col-span-1">
            <span class="{{ $statLabel }}">{{ __('Spent on games') }}</span>
            <span class="{{ $statValue }}" x-text="stats.spent"></span>
            <span class="{{ $statHint }}" x-text="stats.priced"></span>
        </div>
    </div>

    <x-ui.card class="flex flex-col gap-3 p-4">
        <div class="text-[15px] font-semibold text-ink">{{ __('Split by status') }}</div>
        <div class="flex h-2 overflow-hidden rounded-full bg-sand">
            <template x-for="group in listGroups" x-bind:key="group.id">
                <span x-bind:title="statuses[group.id].label" x-bind:class="statusDot[group.id]" x-bind:style="'width: ' + group.share + '%'"></span>
            </template>
        </div>
        <div class="flex flex-wrap gap-x-4 gap-y-1.5 text-[13px] text-ink-soft">
            <template x-for="group in listGroups" x-bind:key="group.id">
                <span class="inline-flex items-center gap-1.5">
                    <span class="size-2 rounded-full" x-bind:class="statusDot[group.id]"></span>
                    <span x-text="statuses[group.id].label"></span>
                    <b class="font-semibold text-ink" x-text="group.list.length"></b>
                </span>
            </template>
        </div>
    </x-ui.card>

    <template x-for="group in listGroups" x-bind:key="group.id">
        <section class="flex flex-col gap-2">
            <div class="flex flex-wrap items-baseline gap-x-2.5">
                <h2 class="font-fraunces text-[20px] font-semibold text-ink" x-text="statuses[group.id].label"></h2>
                <span class="text-[13px] text-muted" x-text="group.info"></span>
            </div>
            <x-ui.card>
                <div class="hidden border-b border-divider px-4 py-2.5 text-[11px] font-semibold uppercase tracking-[0.09em] text-muted {{ $columns }}">
                    <span>{{ __('Game') }}</span>
                    <span>{{ __('Markers') }}</span>
                    <span>{{ __('Completion') }}</span>
                    <span>{{ __('Game badge') }}</span>
                    <span>{{ __('Priority') }}</span>
                    <span class="text-right">{{ __('Playtime') }}</span>
                </div>
                <template x-for="g in group.list" x-bind:key="g.id">
                    <a
                        x-bind:href="showUrl(g.id)"
                        x-on:click="open(g, $event)"
                        x-bind:aria-pressed="picking ? isPicked(g.id) : null"
                        class="flex items-center gap-3 border-b border-divider px-4 py-2 text-[14px] text-ink last:border-b-0 hover:bg-selected lg:items-center {{ $columns }}"
                        x-bind:class="picking && isPicked(g.id) ? 'bg-today/60' : (g.deal && 'bg-sage-light shadow-[inset_3px_0_0_var(--color-forest)]')">
                        <span class="flex min-w-0 flex-1 items-center gap-3">
                            <template x-if="picking">
                                <span aria-hidden="true" class="flex size-5 shrink-0 items-center justify-center rounded-[6px] border-2" x-bind:class="isPicked(g.id) ? 'border-terracotta bg-terracotta text-white' : 'border-field bg-surface text-transparent'">
                                    <x-icon.check class="size-3.5" />
                                </span>
                            </template>
                            <span class="relative block aspect-[3/4] w-[30px] shrink-0 overflow-hidden rounded-[4px] bg-sand">
                                <template x-if="g.cover">
                                    <img x-bind:src="imageUrl(g.cover)" alt="" loading="lazy" decoding="async" class="absolute inset-0 size-full object-cover">
                                </template>
                            </span>
                            <span class="flex min-w-0 flex-col">
                                <span class="flex min-w-0 items-center gap-2">
                                    <span class="truncate font-semibold" x-text="g.title"></span>
                                    <template x-if="g.deal">
                                        <span data-deal class="inline-flex shrink-0 items-center gap-1 rounded-full bg-sage-light px-[9px] py-[2px] text-[12px] font-bold whitespace-nowrap text-forest ring-1 ring-sage/40"><x-icon.tag class="size-3" /><span x-text="t.deal"></span></span>
                                    </template>
                                </span>
                                <span class="truncate text-[13px] font-semibold text-forest" x-show="g.deal" x-text="g.meta"></span>
                                <span class="truncate text-[13px] text-muted lg:hidden" x-show="rowSummary(g)" x-text="rowSummary(g)"></span>
                            </span>
                        </span>
                        <span class="hidden truncate text-muted lg:block" x-text="markers(g) || '—'"></span>
                        <span class="hidden truncate lg:block" x-text="completionLabel(g) || '—'"></span>
                        <span class="hidden truncate lg:block" x-text="badgeLabel(g) || '—'"></span>
                        <span class="hidden truncate text-muted lg:block" x-text="priorityLabel(g) || '—'"></span>
                        <span class="shrink-0 text-right tabular-nums" x-text="g.hours != null ? hours(g.hours) : '—'"></span>
                    </a>
                </template>
            </x-ui.card>
        </section>
    </template>
</div>
