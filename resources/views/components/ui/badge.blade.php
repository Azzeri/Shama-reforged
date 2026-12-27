@props(['tone' => 'plain'])

{{-- Small status mark. Tones: todo (terracotta tint), watch (gold), done (sage), plain (sand). --}}
@php
$tones = [
    'todo' => 'bg-today text-today-ink',
    'watch' => 'bg-gold-light text-gold-dark',
    'done' => 'bg-sage-light text-forest',
    'plain' => 'bg-sand text-ink-soft',
];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full px-[9px] py-[3px] text-[12px] font-semibold whitespace-nowrap ' . ($tones[$tone] ?? $tones['plain'])]) }}>{{ $slot }}</span>
