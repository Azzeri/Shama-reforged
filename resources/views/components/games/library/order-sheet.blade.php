{{--
    Editor of the status order (library tabs and list groups): move a status up or down, save,
    or go back to the default order. Lives inside the Alpine scope of the games page.
--}}
<x-ui.sheet :title="__('Status order')" x-close="orderOpen = false">
    <p class="mb-3 text-[13px] text-muted">{{ __('The order of the library tabs and of the groups in the list. “All” always comes right after “Finished”.') }}</p>
    <ol class="flex flex-col">
        <template x-for="(id, index) in orderDraft" x-bind:key="id">
            <li class="flex min-h-12 items-center gap-2.5 border-b border-divider last:border-b-0">
                <span class="size-2 shrink-0 rounded-full" x-bind:class="statusDot[id]"></span>
                <span class="flex-1 text-[15px] font-medium text-ink" x-text="statuses[id].label"></span>
                <button type="button" x-on:click="moveStatus(index, -1)" x-bind:disabled="index === 0" aria-label="{{ __('Move up') }}" class="flex size-10 items-center justify-center rounded-full border border-field bg-surface text-ink disabled:opacity-35">
                    <x-icon.chevron-up class="size-4" />
                </button>
                <button type="button" x-on:click="moveStatus(index, 1)" x-bind:disabled="index === orderDraft.length - 1" aria-label="{{ __('Move down') }}" class="flex size-10 items-center justify-center rounded-full border border-field bg-surface text-ink disabled:opacity-35">
                    <x-icon.chevron-down class="size-4" />
                </button>
            </li>
        </template>
    </ol>
    <x-slot:footer>
        <div class="flex items-center gap-3">
            <button type="button" x-on:click="storeOrder(true)" class="h-11 px-1 text-[14px] font-semibold text-terracotta">{{ __('Restore the default order') }}</button>
            <button type="button" x-on:click="storeOrder(false)" class="ml-auto h-11 rounded-full bg-terracotta px-[22px] text-[14px] font-semibold text-white hover:bg-terracotta-dark">{{ __('Save') }}</button>
        </div>
    </x-slot:footer>
</x-ui.sheet>
