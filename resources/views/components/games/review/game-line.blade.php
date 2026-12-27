@props(['game', 'hint' => null])

{{-- A game in a review row: small cover, title linking to the game, a line of detail under it. --}}
<div {{ $attributes->merge(['class' => 'flex min-w-0 items-center gap-3']) }}>
    <x-games.review.thumb :game="$game" />
    <div class="min-w-0">
        <a href="{{ route('games.show', $game['id']) }}" wire:navigate class="block text-[15px] font-semibold leading-snug text-ink">{{ $game['title'] }}</a>
        @if ($hint)
        <div class="text-[13px] leading-snug text-muted">{{ $hint }}</div>
        @endif
    </div>
</div>
