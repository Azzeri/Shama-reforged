@props(['dlc'])

{{-- Status chips of one DLC, saved at once (wire:click="setDlcStatus"); picking the current status clears it. --}}
@use('App\Dashboard\Card\CardLabels')
@use('App\Dashboard\Dlc\DlcStatus')
<div role="group" aria-label="{{ __('DLC status') }}" {{ $attributes->merge(['class' => 'flex flex-wrap gap-1.5']) }}>
    @foreach (CardLabels::dlcStatuses() as $value => $label)
    <x-ui.chip :active="$dlc['status'] === $value" :color="$value === DlcStatus::Finished->value ? 'sage' : 'ink'" wire:click="setDlcStatus({{ $dlc['id'] }}, '{{ $value }}')" class="h-8! px-3! text-[13px]!">{{ $label }}</x-ui.chip>
    @endforeach
</div>
