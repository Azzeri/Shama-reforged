@props(['badge' => null])

{{-- Game badge choice saved at once (wire:click="setBadge"); the empty value takes the badge away. --}}
@use('App\Dashboard\Card\CardLabels')
<x-ui.segmented aria-label="{{ __('Game badge') }}" {{ $attributes }}>
    @foreach (CardLabels::badges() as $value => $label)
    <x-games.card.seg-button :active="(string) $badge === (string) $value" wire:click="setBadge('{{ $value }}')">{{ $label }}</x-games.card.seg-button>
    @endforeach
</x-ui.segmented>
