@props(['kind', 'model', 'has' => false, 'addLabel', 'changeLabel'])

{{-- Pencil over a game image: opens "Change / Remove"; the picked file goes straight to the Livewire upload. --}}
<div
    x-data="{ open: false }"
    x-on:click.outside="open = false"
    x-on:keydown.escape.window="open = false"
    {{ $attributes->merge(['class' => 'absolute right-2 top-2 z-10']) }}>
    <button
        type="button"
        x-on:click="open = ! open"
        x-bind:aria-expanded="open"
        aria-label="{{ $has ? $changeLabel : $addLabel }}"
        class="flex size-9 items-center justify-center rounded-full border border-field bg-surface text-ink shadow-[0_1px_2px_rgba(31,27,22,0.12)]">
        <x-icon.pencil class="size-4" wire:loading.remove wire:target="{{ $model }}" />
        <span wire:loading wire:target="{{ $model }}" class="text-[12px] font-semibold">…</span>
    </button>
    <div x-show="open" style="display: none" role="menu" class="absolute right-0 mt-1 w-52 rounded-[14px] border border-line bg-surface p-1 shadow-[0_12px_30px_rgba(31,27,22,0.18)]">
        <label role="menuitem" class="flex min-h-11 cursor-pointer items-center rounded-[10px] px-3 text-[14px] font-medium text-ink hover:bg-sand">
            {{ $has ? $changeLabel : $addLabel }}
            <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="sr-only" wire:model="{{ $model }}" x-on:change="open = false" />
        </label>
        @if ($has)
        <button type="button" role="menuitem" wire:click="removeImage('{{ $kind }}')" x-on:click="open = false" class="flex min-h-11 w-full items-center rounded-[10px] px-3 text-left text-[14px] font-medium text-terracotta hover:bg-sand">{{ __('Remove') }}</button>
        @endif
    </div>
</div>
