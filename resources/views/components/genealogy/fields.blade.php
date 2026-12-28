@props(['sex' => '', 'focus' => false])

@use('App\Genealogy\Sex')

@php
    $female = $sex === Sex::Female->value;
    $male = $sex === Sex::Male->value;
@endphp

{{--
    The fields describing a person, shared by the full form and the quick edit on the person's
    card. The host component owns the properties: sex, givenName, surname, maidenName, birth,
    death, place. With $focus the cursor starts in the first name.
--}}
<div>
    <x-ui.eyebrow>{{ __('Sex') }}</x-ui.eyebrow>
    <div role="tablist" class="flex gap-1 rounded-[14px] bg-sand p-1">
        @foreach ([Sex::Female->value => Sex::Female->label(), Sex::Male->value => Sex::Male->label(), '' => __('Not known')] as $value => $label)
        <button type="button" role="tab" aria-selected="{{ $sex === (string) $value ? 'true' : 'false' }}" wire:click="$set('sex', '{{ $value }}')" @class([
            'h-9 flex-auto whitespace-nowrap rounded-[10px] px-2 text-[14px] font-medium transition-colors',
            'bg-surface font-semibold text-ink shadow-[0_1px_2px_rgba(31,27,22,0.12)]' => $sex === (string) $value,
            'text-muted' => $sex !== (string) $value,
        ])>{{ $label }}</button>
        @endforeach
    </div>
</div>

<label class="block">
    <x-ui.eyebrow>{{ __('First name') }}</x-ui.eyebrow>
    @if ($focus)
    <x-ui.text-input wire:model="givenName" x-init="$nextTick(() => $el.focus())" class="w-full" autocomplete="off" />
    @else
    <x-ui.text-input wire:model="givenName" class="w-full" autocomplete="off" />
    @endif
</label>
<div class="grid grid-cols-2 gap-3">
    <label class="block min-w-0">
        <x-ui.eyebrow>{{ __('Surname') }}</x-ui.eyebrow>
        <x-ui.text-input wire:model="surname" class="w-full" autocomplete="off" />
    </label>
    <label class="block min-w-0">
        <x-ui.eyebrow>{{ __('Maiden name') }}</x-ui.eyebrow>
        <x-ui.text-input wire:model="maidenName" class="w-full" autocomplete="off" />
    </label>
    <label class="block min-w-0">
        <x-ui.eyebrow>{{ $female ? __('Born (she)') : ($male ? __('Born (he)') : __('Born')) }}</x-ui.eyebrow>
        <x-ui.text-input wire:model="birth" placeholder="{{ __('year or date') }}" class="w-full" autocomplete="off" />
    </label>
    <label class="block min-w-0">
        <x-ui.eyebrow>{{ $female ? __('Died (she)') : ($male ? __('Died (he)') : __('Died')) }}</x-ui.eyebrow>
        <x-ui.text-input wire:model="death" placeholder="{{ __('year or date') }}" class="w-full" autocomplete="off" />
    </label>
</div>
<label class="block">
    <x-ui.eyebrow>{{ __('Place') }}</x-ui.eyebrow>
    <x-ui.text-input wire:model="place" placeholder="{{ __('where they come from or lived') }}" class="w-full" autocomplete="off" />
</label>
