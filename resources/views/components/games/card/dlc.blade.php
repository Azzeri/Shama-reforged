@props(['dlc'])

{{-- One DLC on the game card: thumbnail, name, status chips, purchase data, actions and a note saved on blur. --}}
@use('App\Dashboard\Card\CardFormat')
@use('App\Dashboard\Dlc\DlcStatus')
@php
$manual = $dlc['igdbId'] === null;
$owned = in_array($dlc['status'], [DlcStatus::ToPlay->value, DlcStatus::Finished->value], true);
$meta = array_filter([
    $dlc['kind'] ?? ($manual ? __('Added by hand') : null),
    $dlc['releaseDate'] ? __('release :date', ['date' => CardFormat::date($dlc['releaseDate'])]) : __('no release date'),
]);
@endphp
<div {{ $attributes->merge(['class' => 'space-y-2.5 border-t border-divider px-4 py-3.5']) }}>
    <div class="flex items-center gap-3">
        <span class="relative block h-11 w-[72px] shrink-0 overflow-hidden rounded-[10px] bg-sand">
            @if ($dlc['imageUrl'])
            <img src="{{ $dlc['imageUrl'] }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover">
            @endif
        </span>
        <div class="min-w-0 flex-1">
            <div class="text-[15px] font-semibold leading-snug text-ink">{{ $dlc['title'] }}</div>
            <div class="text-[13px] text-muted">{{ implode(' · ', $meta) }}</div>
        </div>
    </div>
    <x-games.card.dlc-status :dlc="$dlc" />
    @if ($dlc['status'] === null)
    <p class="text-[13px] font-semibold text-gold-dark">{{ __('New DLC from the game database – pick a status or hide it.') }}</p>
    @endif
    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] text-muted">
        @if ($owned)
        <span>{{ __('Bought on') }} <b class="font-semibold text-ink">{{ CardFormat::date($dlc['purchaseDate']) ?: '—' }}</b></span>
        <span>{{ __('Price') }} <b class="font-semibold text-ink">{{ $dlc['purchasePrice'] !== null ? CardFormat::money($dlc['purchasePrice']) : '—' }}</b></span>
        @endif
        @if ($dlc['status'] === DlcStatus::ToBuy->value)
        <button type="button" wire:click="openDlcBought({{ $dlc['id'] }})" class="inline-flex h-8 items-center rounded-full bg-terracotta px-3 text-[13px] font-semibold text-white">{{ __('Bought') }} →</button>
        @endif
        <x-games.card.link-button wire:click="openDlcEdit({{ $dlc['id'] }})">{{ __('Edit') }}</x-games.card.link-button>
        <x-games.card.link-button muted wire:click="hideDlc({{ $dlc['id'] }})">{{ __('Hide') }}</x-games.card.link-button>
        @if ($manual)
        <x-games.card.link-button muted wire:click="deleteDlc({{ $dlc['id'] }})">{{ __('Delete') }}</x-games.card.link-button>
        @endif
    </div>
    <x-ui.text-input
        value="{{ $dlc['note'] }}"
        placeholder="{{ __('Note to the DLC') }}"
        aria-label="{{ __('Note to the DLC :name', ['name' => $dlc['title']]) }}"
        wire:change="saveDlcNote({{ $dlc['id'] }}, $event.target.value)"
        class="h-10! w-full text-[14px]!" />
</div>
