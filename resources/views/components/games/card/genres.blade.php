@props(['genres' => []])

{{-- Genre chips of the game with "+ Genre": a small inline field that adds one more genre to the game. --}}
@foreach ($genres as $genre)
<span class="inline-flex h-7 items-center rounded-full bg-sand px-2.5 text-[13px] font-medium text-ink-soft">{{ $genre }}</span>
@endforeach
<span x-data="{ adding: false }" class="inline-flex items-center gap-2">
    <button type="button" x-show="! adding" x-on:click="adding = true; $nextTick(() => $refs.name.focus())" class="inline-flex h-7 items-center gap-1 rounded-full border border-dashed border-field px-2.5 text-[13px] font-medium text-ink-soft">
        <x-icon.plus class="size-3" />{{ __('Genre') }}
    </button>
    <span x-show="adding" style="display: none" class="inline-flex items-center gap-2">
        <x-ui.text-input
            x-ref="name"
            wire:model="newGenre"
            wire:keydown.enter="addGenre"
            x-on:keydown.enter="adding = false"
            x-on:keydown.escape.stop="adding = false"
            maxlength="40"
            aria-label="{{ __('Genre name') }}"
            class="h-9! w-40 text-[14px]!" />
        <button type="button" wire:click="addGenre" x-on:click="adding = false" class="inline-flex min-h-9 items-center text-[14px] font-semibold text-terracotta">{{ __('Add') }}</button>
    </span>
</span>
