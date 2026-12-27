{{--
    One group of quests (Alpine scope: `group`): a row with the name, the count
    and the progress bar that opens the list below it; the quests come either
    straight under the group or in collapsible sub-groups (table headers on UESP).
--}}
<div class="border-t border-divider first-of-type:border-t-0">
    <div class="flex items-center gap-2 lg:gap-4 lg:px-5">
        <button type="button" x-on:click="toggle(group.id)" :aria-expanded="open[group.id] ? 'true' : 'false'"
            class="flex min-w-0 flex-1 flex-col gap-2 px-3.5 py-3 text-left lg:min-h-[60px] lg:flex-row lg:items-center lg:gap-4 lg:px-0 lg:py-0">
            <span class="flex items-center gap-2 lg:min-w-0 lg:flex-1">
                <span class="min-w-0 flex-1 text-[15px] font-semibold text-ink lg:text-[16px]" x-text="group.name"></span>
                <span class="whitespace-nowrap text-[13px] tabular-nums lg:hidden"
                    :class="group.total > 0 && group.done === group.total ? 'font-semibold text-forest' : 'text-muted'"
                    x-text="group.done + ' / ' + group.total"></span>
                <span class="flex text-faint transition-transform lg:hidden" :class="open[group.id] ? 'rotate-90' : ''"><x-icon.chevron-right class="size-[18px]" /></span>
            </span>
            <span class="hidden whitespace-nowrap text-[13px] tabular-nums lg:inline"
                :class="group.total > 0 && group.done === group.total ? 'font-semibold text-forest' : 'text-muted'"
                x-text="group.done + ' / ' + group.total"></span>
            <x-quests.bar done="group.done" total="group.total" class="lg:w-[220px] lg:shrink-0" />
        </button>
        <template x-if="! group.orphan">
            <span class="hidden shrink-0 items-center lg:flex">
                <button type="button" x-on:click="save(group.keys, 'done')" title="{{ __('Mark all quests in this group as done') }}" class="h-9 px-2 text-[14px] font-semibold text-terracotta">{{ __('Complete all') }}</button>
                <button type="button" x-on:click="save(group.keys, 'skipped')" title="{{ __('Skip all quests in this group') }}" class="h-9 px-2 text-[14px] font-medium text-ink-soft">{{ __('Skip all') }}</button>
                <button type="button" x-on:click="save(group.keys, 'todo')" title="{{ __('Reset all quests in this group to to-do') }}" class="h-9 px-2 text-[14px] font-medium text-ink-soft">{{ __('Clear') }}</button>
            </span>
        </template>
        <button type="button" x-on:click="toggle(group.id)" tabindex="-1" aria-hidden="true" class="hidden h-9 items-center text-faint transition-transform lg:flex" :class="open[group.id] ? 'rotate-90' : ''">
            <x-icon.chevron-right class="size-[18px]" />
        </button>
    </div>

    <template x-if="open[group.id]">
        <div class="border-t border-divider">
            <template x-if="! group.orphan">
                <div class="flex flex-wrap items-center gap-x-1 border-b border-divider px-1.5 lg:hidden">
                    <button type="button" x-on:click="save(group.keys, 'done')" class="h-10 px-2 text-[14px] font-semibold text-terracotta">{{ __('Complete all') }}</button>
                    <button type="button" x-on:click="save(group.keys, 'skipped')" class="h-10 px-2 text-[14px] font-medium text-ink-soft">{{ __('Skip all') }}</button>
                    <button type="button" x-on:click="save(group.keys, 'todo')" class="h-10 px-2 text-[14px] font-medium text-ink-soft">{{ __('Clear') }}</button>
                </div>
            </template>

            <div>
            <template x-for="part in group.parts" :key="part.id">
                <div class="border-t border-divider first-of-type:border-t-0">
                    <template x-if="part.name === ''">
                        <ul>
                            <template x-for="row in part.rows" :key="row.q.key">
                                <x-quests.row />
                            </template>
                        </ul>
                    </template>
                    <template x-if="part.name !== ''">
                        <div>
                            <div class="flex items-center gap-2 bg-letter pr-3.5 lg:pr-5">
                                <button type="button" x-on:click="toggle(part.id)" :aria-expanded="open[part.id] ? 'true' : 'false'"
                                    class="flex min-h-11 min-w-0 flex-1 items-center gap-2 py-2 pl-3.5 text-left lg:pl-5">
                                    <span class="flex text-muted transition-transform" :class="open[part.id] ? 'rotate-90' : ''"><x-icon.chevron-right class="size-4" /></span>
                                    <span class="min-w-0 flex-1 text-[14px] font-semibold leading-snug text-ink" x-text="part.name"></span>
                                </button>
                                <x-quests.bulk-buttons keys="part.keys" />
                                <span class="inline-flex min-w-[3.25rem] justify-center rounded-full px-[9px] py-[3px] text-[12px] font-semibold whitespace-nowrap tabular-nums"
                                    :class="part.total > 0 && part.done === part.total ? 'bg-sage text-white' : 'bg-surface text-ink-soft'"
                                    x-text="part.done + ' / ' + part.total"></span>
                            </div>
                            <template x-if="open[part.id]">
                                <ul>
                                    <template x-for="row in part.rows" :key="row.q.key">
                                        <x-quests.row />
                                    </template>
                                </ul>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
            </div>
        </div>
    </template>
</div>
