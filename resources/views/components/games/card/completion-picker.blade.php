@props(['game', 'columns' => 'sm:grid-cols-3'])

{{-- "My set" of a finished game, saved at once (wire:click="setCompletion"); each option shows its playthrough time. --}}
@use('App\Dashboard\Card\CardFormat')
@use('App\Dashboard\Card\CardLabels')
<div role="group" aria-label="{{ __('My set') }}" {{ $attributes->merge(['class' => 'grid gap-2 ' . $columns]) }}>
    @foreach (CardLabels::completions() as $option)
    @php $active = $game['completion'] === $option['id']; @endphp
    <button type="button" aria-pressed="{{ $active ? 'true' : 'false' }}" wire:click="setCompletion('{{ $option['id'] }}')" @class(['flex items-center gap-2.5 rounded-[14px] border px-3 py-2.5 text-left transition-colors', 'border-sage bg-sage-light' => $active, 'border-field bg-surface' => ! $active])>
        <x-icon.trophy class="size-5 shrink-0 {{ $active ? 'text-forest' : 'text-muted' }}" />
        <span class="min-w-0">
            <span class="block text-[14px] font-semibold text-ink">{{ $option['label'] }}</span>
            <span class="block text-[13px] text-muted">{{ $option['hint'] }}@if ($game[$option['hltb']] !== null) · ~{{ CardFormat::hours($game[$option['hltb']]) }}@endif</span>
        </span>
    </button>
    @endforeach
</div>
