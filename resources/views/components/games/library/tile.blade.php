{{--
    One game in the library grid. Lives inside the Alpine scope of the games page (x-for over `g`):
    cover with markers (a to-buy game at a deal price gets the "Deal" mark), title, status marks and the status-dependent third line.
--}}
<a
    x-bind:href="showUrl(g.id)"
    x-on:click="open(g, $event)"
    x-bind:aria-pressed="picking ? isPicked(g.id) : null"
    x-bind:title="g.waits ? t.first.replace(':title', g.waits) : null"
    class="group flex min-w-0 flex-col gap-2">
    <span
        class="relative block aspect-[3/4] overflow-hidden rounded-[14px] bg-sand transition-shadow"
        x-bind:class="{
            'ring-[3px] ring-terracotta ring-offset-2 ring-offset-cream': picking && isPicked(g.id),
            'ring-2 ring-gold': g.badge === ids.goldBadge && ! (picking && isPicked(g.id)),
            'ring-[3px] ring-forest ring-offset-2 ring-offset-cream': g.deal && g.badge !== ids.goldBadge && ! (picking && isPicked(g.id)),
        }">
        <template x-if="g.cover">
            <img x-bind:src="imageUrl(g.cover)" alt="" loading="lazy" decoding="async" class="absolute inset-0 size-full object-cover">
        </template>
        <template x-if="! g.cover">
            <span class="absolute inset-x-3 bottom-3 font-fraunces text-[16px] font-semibold leading-tight text-ink" x-text="g.title"></span>
        </template>
        <span class="absolute left-2 top-2 flex max-w-[calc(100%-1rem)] flex-col items-start gap-1">
            <template x-if="g.deal">
                <span data-deal class="inline-flex items-center gap-1 rounded-full bg-forest px-[9px] py-[3px] text-[12px] font-bold leading-[1.4] whitespace-nowrap text-surface"><x-icon.tag class="size-3" /><span x-text="t.deal"></span></span>
            </template>
            <template x-if="g.badge">
                <span class="rounded-full px-[9px] py-[3px] text-[12px] font-bold leading-[1.4] whitespace-nowrap" x-bind:class="g.badge === ids.goldBadge ? 'bg-gold text-ink' : 'bg-surface text-ink-soft'" x-text="badgeLabel(g)"></span>
            </template>
            <template x-if="g.coop">
                <span class="rounded-full bg-surface px-[9px] py-[3px] text-[12px] font-semibold leading-[1.4] whitespace-nowrap text-ink-soft" x-text="t.coop"></span>
            </template>
            <template x-if="g.weak">
                <span class="rounded-full bg-surface px-[9px] py-[3px] text-[12px] font-semibold leading-[1.4] whitespace-nowrap text-ink-soft" x-text="t.weak"></span>
            </template>
        </span>
        <template x-if="picking">
            <span aria-hidden="true" class="absolute right-2 top-2 flex size-7 items-center justify-center rounded-full border-2" x-bind:class="isPicked(g.id) ? 'border-terracotta bg-terracotta text-white' : 'border-field bg-surface text-transparent'">
                <x-icon.check class="size-4" />
            </span>
        </template>
    </span>
    <span class="text-[15px] font-semibold leading-snug text-ink" x-text="g.title"></span>
    <span class="flex flex-wrap gap-1.5">
        <span class="rounded-full px-[9px] py-[3px] text-[12px] font-semibold whitespace-nowrap" x-bind:class="statusTone[g.status]" x-text="statuses[g.status].label"></span>
        <template x-if="g.completion">
            <span class="inline-flex items-center gap-1 rounded-full px-[9px] py-[3px] text-[12px] font-semibold whitespace-nowrap" x-bind:class="completionTone[g.completion]">
                <x-icon.trophy class="size-3" /><span x-text="completions[g.completion]"></span>
            </span>
        </template>
        <template x-if="g.priority === ids.radar">
            <span class="rounded-full bg-gold-light px-[9px] py-[3px] text-[12px] font-semibold whitespace-nowrap text-gold-dark" x-text="priorities[g.priority]"></span>
        </template>
        <template x-if="g.dlcTotal">
            <span class="rounded-full bg-sand px-[9px] py-[3px] text-[12px] font-semibold whitespace-nowrap text-ink-soft" title="{{ __('Finished DLC') }}" x-text="'DLC ' + (g.dlcDone ?? 0) + '/' + g.dlcTotal"></span>
        </template>
        <template x-if="g.waits">
            <span class="rounded-full bg-sand px-[9px] py-[3px] text-[12px] font-semibold text-ink-soft">{{ __('Waits for the previous part') }}</span>
        </template>
    </span>
    <template x-if="g.meta">
        <span class="text-[13px]" x-bind:class="g.deal ? 'font-semibold text-forest' : 'text-muted'" x-text="g.meta"></span>
    </template>
</a>
