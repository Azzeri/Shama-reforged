@props(['filter', 'count'])

{{-- Filter chip with a count; selected when the Alpine `filter` equals $filter. --}}
<button type="button"
    x-on:click="setFilter('{{ $filter }}')"
    :aria-pressed="filter === '{{ $filter }}' ? 'true' : 'false'"
    :class="filter === '{{ $filter }}' ? 'bg-ink border-ink text-surface' : 'border-field bg-surface text-ink'"
    {{ $attributes->merge(['class' => 'inline-flex h-9 shrink-0 items-center gap-1.5 rounded-full border px-3.5 text-[14px] font-medium whitespace-nowrap transition-colors']) }}>
    {{ $slot }}<span class="font-normal opacity-75 tabular-nums" x-text="{{ $count }}"></span>
</button>
