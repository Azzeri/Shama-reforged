@props(['label', 'model', 'partial' => null, 'missing' => false])

{{--
    Date picker. A partial date (a year or a month alone, e.g. from the import) does not fit a date
    input: it is shown under the field and stays until an exact date is picked.
--}}
<x-games.card.field :label="$label" :missing="$missing">
    <x-ui.text-input type="date" min="1970-01-01" max="2100-12-31" wire:model="{{ $model }}" class="w-full" />
    @if ($partial)
    <span class="mt-1 block text-[13px] text-muted">{{ __('Partial date: :date · stays until you pick an exact one', ['date' => $partial]) }}</span>
    @endif
</x-games.card.field>
