@props(['status'])

{{-- Status choice saved at once (wire:click="setStatus"): the statuses split into "I have it" and "I don't". --}}
@use('App\Dashboard\Card\CardLabels')
<div role="group" aria-label="{{ __('Status') }}" {{ $attributes->merge(['class' => 'space-y-2']) }}>
    @foreach (CardLabels::statusGroups() as $group => $statuses)
    <div class="flex flex-wrap items-center gap-2">
        <span class="w-[68px] shrink-0 text-[13px] text-muted">{{ $group === 'owned' ? __('I have it') : __('I don’t') }}</span>
        @foreach ($statuses as $option)
        <x-ui.chip :active="$status === $option" wire:click="setStatus('{{ $option->value }}')">{{ CardLabels::status($option->value) }}</x-ui.chip>
        @endforeach
    </div>
    @endforeach
</div>
