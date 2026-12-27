@props(['rows' => []])

{{-- Playthrough times as bars: the game database's three times and, in terracotta, the player's own. --}}
@if ($rows === [])
<p class="text-[14px] text-muted">{{ __('The game database has no playthrough time.') }}</p>
@else
<div class="space-y-2.5">
    @foreach ($rows as $row)
    <div @class(['grid grid-cols-[84px_minmax(0,1fr)_64px] items-center gap-3 text-[14px] text-ink', 'font-semibold' => $row['mine']])>
        <span>{{ $row['label'] }}</span>
        <span class="flex h-2 overflow-hidden rounded-full bg-sand">
            <span @class(['rounded-full', 'bg-terracotta' => $row['mine'], 'bg-sage' => ! $row['mine']]) style="width: {{ $row['share'] }}%"></span>
        </span>
        <span class="text-right">{{ $row['value'] }}</span>
    </div>
    @endforeach
</div>
@endif
