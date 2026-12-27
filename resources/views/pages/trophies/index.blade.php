<?php

use App\Dashboard\Dashboard;
use App\Dashboard\Screens\TrophyRoom;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::app')] class extends Component {
    public function render()
    {
        return $this->view()->title(__('Trophies'));
    }

    #[Computed]
    public function room(): TrophyRoom
    {
        return TrophyRoom::of(Dashboard::games()->library(Dashboard::today()));
    }
}; ?>

@php($room = $this->room)
<section class="w-full space-y-6 lg:max-w-[1180px] lg:space-y-9 lg:px-6 lg:pt-5">
    <x-ui.page-header :title="__('Trophies')" />

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
        <x-ui.stat :label="__('Gold games')" :value="count($room->gold)" tone="gold" />
        <x-ui.stat :label="__('Silver games')" :value="count($room->silver)" />
        <x-ui.stat :label="__('Gold sets')" :value="count($room->goldSets)" tone="gold" />
        <x-ui.stat :label="__('Silver sets')" :value="count($room->silverSets)" />
    </div>

    <div class="space-y-3">
        <h2 class="flex items-center gap-2 font-fraunces text-[22px] font-semibold text-ink">
            <span class="text-gold" aria-hidden="true">★</span>{{ __('Gold games') }}
        </h2>
        @if ($room->gold === [])
        <p class="text-[14px] text-muted">{{ __('You give the gold badge on the game page, in the "Game badge" section.') }}</p>
        @else
        <div class="rounded-[20px] border border-line bg-gold-light p-3.5 lg:p-6">
            <div class="grid grid-cols-3 gap-x-3 gap-y-5 sm:grid-cols-4 lg:grid-cols-6 lg:gap-x-5 xl:grid-cols-7">
                @foreach ($room->gold as $game)
                <x-games.trophies.exhibit :game="$game" gold wire:key="gold-{{ $game['id'] }}" />
                @endforeach
            </div>
        </div>
        @endif
    </div>

    <div class="space-y-3">
        <h2 class="flex items-baseline gap-2 font-fraunces text-[22px] font-semibold text-ink">
            <span class="text-faint" aria-hidden="true">★</span>{{ __('Silver games') }}
            <span class="font-sans text-[14px] font-medium text-muted">· {{ count($room->silver) }}</span>
        </h2>
        @if ($room->silver === [])
        <p class="text-[14px] text-muted">{{ __('None yet – you give the silver badge on the game page.') }}</p>
        @else
        <div class="grid grid-cols-4 gap-2.5 sm:grid-cols-6 lg:grid-cols-8 lg:gap-3 xl:grid-cols-10">
            @foreach ($room->silver as $game)
            <x-games.trophies.exhibit :game="$game" wire:key="silver-{{ $game['id'] }}" />
            @endforeach
        </div>
        @endif
    </div>

    <div class="space-y-3">
        <div>
            <h2 class="font-fraunces text-[22px] font-semibold text-ink">{{ __('Cup cabinet') }}</h2>
            <p class="text-[14px] text-muted">{{ __('sets I award myself') }}</p>
        </div>
        <x-games.trophies.cabinet :title="__('Gold sets')" :hint="__('I did everything there is to do')" :games="$room->goldSets" gold />
        <x-games.trophies.cabinet :title="__('Silver sets')" :hint="__('Everything within reason')" :games="$room->silverSets" />
    </div>
</section>
