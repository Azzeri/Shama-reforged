@props(['title', 'hint', 'games' => [], 'gold' => false])

{{-- One shelf of the cup cabinet: finished games that earned the gold or the silver completion cup. --}}
<x-ui.card {{ $attributes }}>
    <div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5 px-3.5 py-3 lg:px-5">
        <h3 class="text-[15px] font-semibold text-ink">{{ $title }} · {{ count($games) }}</h3>
        <span class="text-[13px] text-muted">{{ $hint }}</span>
    </div>
    @if ($games === [])
    <p class="border-t border-divider px-3.5 py-3 text-[14px] text-muted lg:px-5">{{ __('Still empty.') }}</p>
    @else
    <ul class="-mb-px grid border-t border-divider sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($games as $game)
        <li class="border-b border-divider">
            <a href="{{ route('games.show', $game['id']) }}" wire:navigate class="flex min-h-[52px] items-center gap-3 px-3.5 py-2 lg:px-5">
                <span @class(['flex size-9 shrink-0 items-center justify-center rounded-full', 'bg-gold-light text-gold-dark' => $gold, 'bg-sand text-muted' => ! $gold])>
                    <x-icon.trophy class="size-5" />
                </span>
                <span class="min-w-0 flex-1 text-[15px] font-medium leading-snug text-ink">
                    {{ $game['title'] }}
                    @if ($game['badge'])
                    <span @class(['text-gold' => $game['badge'] === \App\Dashboard\Game\Badge::Gold->value, 'text-faint' => $game['badge'] !== \App\Dashboard\Game\Badge::Gold->value]) title="{{ $game['badge'] === \App\Dashboard\Game\Badge::Gold->value ? __('Gold game') : __('Silver game') }}">★</span>
                    @endif
                </span>
            </a>
        </li>
        @endforeach
    </ul>
    @endif
</x-ui.card>
