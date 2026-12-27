@props(['label', 'value', 'hint' => null, 'tone' => 'ink'])

{{-- A number with its label: card with an eyebrow, the value in the display font and an optional hint. --}}
@php
$tones = ['ink' => 'text-ink', 'forest' => 'text-forest', 'gold' => 'text-gold-dark', 'terracotta' => 'text-terracotta'];
@endphp
<div {{ $attributes->merge(['class' => 'flex flex-col gap-1 rounded-[20px] border border-line bg-surface px-3.5 py-3 lg:px-5 lg:py-4']) }}>
    <span class="text-[11px] font-semibold uppercase tracking-[0.09em] text-muted">{{ $label }}</span>
    <span class="font-fraunces text-[22px] lg:text-[28px] font-semibold leading-tight {{ $tones[$tone] ?? $tones['ink'] }}">{{ $value }}</span>
    @if ($hint)
    <span class="text-[13px] text-muted">{{ $hint }}</span>
    @endif
</div>
