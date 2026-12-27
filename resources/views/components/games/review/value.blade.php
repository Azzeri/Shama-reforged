@props(['field', 'value', 'label', 'local' => false, 'strong' => false])

{{--
    One side of a change from the game database: my value or the new one. A cover is
    shown as a picture ($local = my file, otherwise the address from the game database).
--}}
@use('App\Dashboard\Screens\ChangeField')
@use('App\Dashboard\Screens\PartialDateText')
@php($kind = ChangeField::tryFrom($field))
<div {{ $attributes->merge(['class' => 'min-w-0 flex-1 rounded-[12px] px-3 py-2 ' . ($strong ? 'bg-today' : 'bg-sand')]) }}>
    <div class="text-[11px] font-semibold uppercase tracking-[0.09em] text-muted">{{ $label }}</div>
    <div @class(['mt-0.5 text-[14px] leading-snug break-words', 'font-semibold text-ink' => $strong, 'text-ink-soft' => ! $strong])>
        @if ($value === null || $value === [] || $value === '')
        <span class="font-normal text-muted">{{ __('none') }}</span>
        @elseif ($kind === ChangeField::Cover)
        <img src="{{ $local ? route('games.image', basename($value)) : $value }}" alt="" referrerpolicy="no-referrer" class="mt-1 h-[62px] w-[46px] rounded-[4px] object-cover">
        @elseif (is_array($value))
        {{ implode(', ', $value) }}
        @elseif ($kind === ChangeField::ReleaseDate)
        {{ PartialDateText::format($value) }}
        @else
        {{ $value }}
        @endif
    </div>
</div>
