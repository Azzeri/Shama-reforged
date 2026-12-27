{{--
    One quest (Alpine scope: `row` = { q, state, changed, isNew, diff }): the
    three-state switch, the name linking to UESP, its marks and description, and
    for a skipped quest whose page changed the box with what to do about it.
--}}
<li class="flex items-start gap-3 border-t border-divider px-3.5 py-3 first-of-type:border-t-0 lg:px-5"
    :class="row.changed ? 'bg-gold-light' : (row.state === 'done' ? 'bg-sage-light' : (row.state === 'skipped' ? 'bg-field-bg' : ''))">
    <div role="group" aria-label="{{ __('Quest status') }}" class="inline-flex shrink-0 overflow-hidden rounded-full border border-field bg-surface text-muted">
        <button type="button" x-on:click="save([row.q.key], 'todo')"
            :title="row.q.orphan ? t.forget : t.todo" :aria-label="row.q.orphan ? t.forget : t.todo"
            :aria-pressed="row.state === 'todo' ? 'true' : 'false'"
            :class="row.state === 'todo' ? 'bg-sand text-ink' : ''"
            class="flex size-9 items-center justify-center transition-colors">
            <x-icon.quest-todo class="size-[18px]" />
        </button>
        <button type="button" x-on:click="save([row.q.key], 'done')"
            title="{{ __('Completed') }}" aria-label="{{ __('Completed') }}"
            :aria-pressed="row.state === 'done' ? 'true' : 'false'"
            :class="row.state === 'done' ? 'bg-sage text-white' : ''"
            class="flex size-9 items-center justify-center border-l border-field transition-colors">
            <x-icon.check class="size-[18px]" />
        </button>
        <button type="button" x-on:click="save([row.q.key], 'skipped')"
            title="{{ __('Skip') }}" aria-label="{{ __('Skip') }}"
            :aria-pressed="row.state === 'skipped' ? 'true' : 'false'"
            :class="row.state === 'skipped' ? 'bg-gold text-ink' : ''"
            class="flex size-9 items-center justify-center border-l border-field transition-colors">
            <x-icon.quest-skip class="size-[18px]" />
        </button>
    </div>

    <div class="min-w-0 flex-1 pt-1.5" :class="row.state === 'skipped' && ! row.changed ? 'opacity-60' : ''">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
            <a :href="row.q.url" target="_blank" rel="noopener"
                class="text-[15px] font-semibold leading-snug hover:underline underline-offset-2"
                :class="row.state === 'done' ? 'text-forest line-through decoration-1' : 'text-ink'"
                x-text="row.q.name"></a>
            <x-ui.badge tone="todo" x-show="row.isNew">{{ __('New quest') }}</x-ui.badge>
            <x-ui.badge tone="watch" x-show="row.changed">{{ __('Changed') }}</x-ui.badge>
            <x-ui.badge tone="plain" x-show="row.q.dup" title="{{ __('This quest is listed in more than one place') }}">{{ __('Listed twice') }}</x-ui.badge>
        </div>
        <p class="mt-0.5 max-w-[68ch] text-[14px] leading-snug text-muted" x-show="row.q.description" x-text="row.q.description"></p>
        <p class="mt-0.5 text-[12px] text-muted" x-show="row.q.where" x-text="t.wasIn + ' ' + row.q.where"></p>

        <template x-if="row.changed">
            <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-xl border border-dashed border-gold px-3 py-2 text-[13px] text-gold-dark">
                <span>{{ __('The UESP page changed since you skipped this quest.') }}</span>
                <a :href="row.diff" target="_blank" rel="noopener" class="font-semibold underline underline-offset-2">{{ __('See changes') }}</a>
                <button type="button" x-on:click="save([row.q.key], 'todo')" class="h-8 rounded-full border border-field bg-surface px-3 font-semibold text-ink">{{ __('Back to to do') }}</button>
                <button type="button" x-on:click="acknowledge([row.q.key])" class="h-8 rounded-full border border-field bg-surface px-3 font-semibold text-ink">{{ __('Keep skipped') }}</button>
            </div>
        </template>
    </div>
</li>
