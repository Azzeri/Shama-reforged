@props(['game'])

{{-- Marker toggles of a game, saved at once (wire:click="toggleTag"). --}}
@use('App\Dashboard\Card\CardLabels')
<div role="group" aria-label="{{ __('Tags') }}" {{ $attributes->merge(['class' => 'flex flex-wrap gap-2']) }}>
    @foreach (CardLabels::tags() as $tag => $label)
    <x-ui.chip :active="$game[$tag]" color="sage" wire:click="toggleTag('{{ $tag }}')">
        @if ($game[$tag])<x-icon.check class="size-3.5" />@else<x-icon.plus class="size-3.5" />@endif
        {{ $label }}
    </x-ui.chip>
    @endforeach
</div>
