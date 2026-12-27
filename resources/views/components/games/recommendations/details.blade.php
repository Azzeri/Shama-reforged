@props(['rec'])

{{-- Details of a recommended game: screenshot gallery (arrow keys step through it), trailer, full description, decisions. --}}
@php
$shots = array_values($rec['screenshots'] ?? []);
$trailer = $rec['trailer'] ?? null;
@endphp
<x-ui.sheet :title="$rec['title']" close="closeDetails" wide>
    <div
        class="space-y-3"
        x-data="{
            shots: @js($shots),
            index: @js($shots !== [] ? 0 : ($trailer ? 'trailer' : 0)),
            step(by) {
                if (this.index !== 'trailer' && this.shots.length) {
                    this.index = (this.index + by + this.shots.length) % this.shots.length;
                }
            },
        }"
        x-on:keydown.arrow-right.window="step(1)"
        x-on:keydown.arrow-left.window="step(-1)">
        <x-games.recommendations.meta :rec="$rec" full class="block text-[13px] leading-snug text-muted" />

        @if ($shots !== [] || $trailer)
        <div class="relative aspect-video w-full overflow-hidden rounded-[14px] bg-ink">
            @if ($trailer)
            <template x-if="index === 'trailer'">
                <iframe src="https://www.youtube-nocookie.com/embed/{{ rawurlencode($trailer) }}?autoplay=1" title="{{ __('Trailer: :title', ['title' => $rec['title']]) }}" allow="autoplay; encrypted-media; fullscreen" allowfullscreen class="absolute inset-0 size-full border-0"></iframe>
            </template>
            @endif
            @if ($shots !== [])
            <template x-if="index !== 'trailer'">
                <img x-bind:src="shots[index].full" x-bind:alt="@js(__('Screenshot')) + ' ' + (index + 1) + ' / ' + shots.length" referrerpolicy="no-referrer" class="absolute inset-0 size-full object-contain">
            </template>
            @if (count($shots) > 1)
            <button type="button" x-show="index !== 'trailer'" x-on:click="step(-1)" aria-label="{{ __('Previous screenshot') }}" class="absolute left-2 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-surface text-ink"><x-icon.chevron-left class="size-5" /></button>
            <button type="button" x-show="index !== 'trailer'" x-on:click="step(1)" aria-label="{{ __('Next screenshot') }}" class="absolute right-2 top-1/2 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-surface text-ink"><x-icon.chevron-right class="size-5" /></button>
            @endif
            @endif
        </div>
        @endif

        @if (count($shots) > 1 || $trailer)
        <div role="group" aria-label="{{ __('Gallery') }}" class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1">
            @if ($trailer)
            <button type="button" x-on:click="index = 'trailer'" x-bind:aria-pressed="index === 'trailer'" class="flex h-14 shrink-0 items-center rounded-[10px] border-2 bg-sand px-3 text-[13px] font-semibold whitespace-nowrap text-ink" x-bind:class="index === 'trailer' ? 'border-terracotta' : 'border-transparent'"><span aria-hidden="true" class="mr-1">▶</span>{{ __('Trailer') }}</button>
            @endif
            @foreach ($shots as $i => $shot)
            <button type="button" x-on:click="index = {{ $i }}" x-bind:aria-pressed="index === {{ $i }}" aria-label="{{ __('Screenshot') }} {{ $i + 1 }}" class="h-14 w-[100px] shrink-0 overflow-hidden rounded-[10px] border-2 bg-sand" x-bind:class="index === {{ $i }} ? 'border-terracotta' : 'border-transparent'">
                <img src="{{ $shot['thumb'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="size-full object-cover">
            </button>
            @endforeach
        </div>
        @endif

        @if ($rec['reason'] ?? '')
        <p class="text-[13px] font-medium leading-snug text-forest">{{ $rec['reason'] }}</p>
        @endif
        @if ($rec['summary'] ?? null)
        <p lang="en" class="text-[15px] leading-relaxed text-ink-soft">{{ $rec['summary'] }}</p>
        @endif
    </div>

    <x-slot:footer>
        <div class="flex gap-3">
            <x-ui.button variant="outline" wire:click="dismiss({{ $rec['igdbId'] }})" wire:loading.attr="disabled">{{ __('Dismiss') }}</x-ui.button>
            <x-ui.button wire:click="add({{ $rec['igdbId'] }})" wire:loading.attr="disabled">{{ __('To check') }}</x-ui.button>
        </div>
    </x-slot:footer>
</x-ui.sheet>
