@props(['active' => false])

{{-- One option of a segmented control (inside <x-ui.segmented> used with a slot). --}}
<button
    type="button"
    aria-pressed="{{ $active ? 'true' : 'false' }}"
    {{ $attributes->class([
        'h-10 min-w-0 flex-1 truncate rounded-[10px] px-2 text-[14px] font-medium transition-colors',
        'bg-surface font-semibold text-ink shadow-[0_1px_2px_rgba(31,27,22,0.12)]' => $active,
        'text-muted' => ! $active,
    ]) }}>{{ $slot }}</button>
