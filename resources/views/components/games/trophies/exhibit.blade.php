@props(['game', 'gold' => false])

{{-- A badge game in the trophy gallery: framed cover; the gold ones also carry a plaque with the title and my note. --}}
@php
$note = $game['badgeNote'] ? '„' . $game['badgeNote'] . '”' : null;
$hint = $gold ? ($note ?? $game['title']) : ($note ? $game['title'] . ' – ' . $note : $game['title']);
@endphp
<a href="{{ route('games.show', $game['id']) }}" wire:navigate title="{{ $hint }}" {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-2']) }}>
    <span @class(['block rounded-[16px] p-[3px]', 'bg-gold' => $gold, 'bg-field' => ! $gold])>
        <x-games.cover :image="$game['coverUrl'] ? basename($game['coverUrl']) : null" :title="$game['title']" />
    </span>
    @if ($gold)
    <span class="block text-center">
        <span class="block text-[14px] font-semibold leading-snug text-ink">{{ $game['title'] }}</span>
        @if ($note)
        <span class="mt-0.5 block text-[13px] leading-snug text-muted line-clamp-2">{{ $note }}</span>
        @endif
    </span>
    @else
    <span class="sr-only">{{ $game['title'] }}</span>
    @endif
</a>
