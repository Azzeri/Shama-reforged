@props(['label', 'value', 'tone' => 'ink'])

{{-- Desktop number tile; $value is a JavaScript expression read by Alpine. --}}
@php
$tones = ['ink' => 'text-ink', 'forest' => 'text-forest', 'gold' => 'text-gold-dark'];
@endphp
<div class="flex flex-col gap-1 rounded-[20px] border border-line bg-surface px-5 py-4">
    <span class="text-[11px] font-semibold uppercase tracking-[0.09em] text-muted">{{ $label }}</span>
    <span class="font-fraunces text-[28px] font-semibold leading-tight tabular-nums {{ $tones[$tone] ?? $tones['ink'] }}" x-text="{{ $value }}"></span>
</div>
