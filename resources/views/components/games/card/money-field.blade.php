@props(['label', 'model'])

{{-- Amount in zloty with the currency after the field. --}}
<x-games.card.field :label="$label">
    <span class="flex items-center gap-2">
        <x-ui.text-input inputmode="decimal" placeholder="0,00" wire:model="{{ $model }}" class="w-full min-w-0" />
        <span aria-hidden="true" class="text-[15px] text-muted">zł</span>
    </span>
</x-games.card.field>
