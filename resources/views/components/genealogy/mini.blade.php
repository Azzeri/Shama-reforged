@props(['person', 'role' => null, 'unknownLabel' => null])

{{--
    A relative in the "nearest family" view on the phone: role, name, years. Tapping moves the
    focus to them; a placeholder for an unknown person opens the form that fills it in.
--}}
@if ($person->is_unknown)
<a href="{{ route('genealogy.edit', ['person' => $person->id]) }}" wire:navigate class="flex min-h-[68px] min-w-0 items-center gap-2 rounded-xl border border-dashed border-field px-3 py-2.5 text-muted">
    <x-icon.plus class="size-[18px]" />
    <span class="min-w-0 text-[15px]">{{ $unknownLabel ?? __('Unknown person') }}</span>
</a>
@else
<button type="button" wire:click="select({{ $person->id }})" class="flex min-w-0 flex-col gap-0.5 rounded-xl bg-surface px-3 py-2.5 text-left {{ $person->is_me ? 'border-2 border-ink' : 'border border-line' }}">
    <span class="text-[13px] text-muted">{{ implode(' · ', array_filter([$role, $person->is_me ? __('me') : null])) }}</span>
    <span class="w-full truncate text-[15px] font-semibold text-ink">{{ $person->fullName() }}</span>
    <span class="w-full truncate text-[13px] text-muted">{{ implode(' · ', array_filter([$person->maiden_name ? __('née :name', ['name' => $person->maiden_name]) : null, $person->years()])) ?: '—' }}</span>
</button>
@endif
