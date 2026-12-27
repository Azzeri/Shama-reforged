@props(['priority' => null])

{{-- Priority choice saved at once (wire:click="setPriority"). --}}
@use('App\Dashboard\Card\CardLabels')
<x-ui.segmented aria-label="{{ __('Priority') }}" {{ $attributes }}>
    @foreach (CardLabels::priorities() as $value => $label)
    <x-games.card.seg-button :active="$priority === $value" wire:click="setPriority('{{ $value }}')">{{ $label }}</x-games.card.seg-button>
    @endforeach
</x-ui.segmented>
