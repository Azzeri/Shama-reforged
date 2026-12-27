@props(['title'])

{{-- The two viewers' own ratings, saved at once (wire:click="rate"); the given number tapped again clears it. --}}
@use('App\Movies\Viewer')
@use('App\Movies\Viewing')
<x-games.card.section :title="__('Our ratings')" :hint="__('tap the number again to clear it')" {{ $attributes }}>
    @foreach (Viewer::cases() as $viewer)
    @php($given = $title->ownRating($viewer))
    <div class="space-y-1.5" wire:key="rating-{{ $viewer->value }}">
        <x-ui.section-label>{{ $viewer->label() }}@if ($given) · <span class="normal-case tracking-normal text-ink">{{ $given }} / {{ Viewing::MAX_RATING }}</span>@endif</x-ui.section-label>
        <div role="group" aria-label="{{ __('Rating — :name', ['name' => $viewer->label()]) }}" class="grid grid-cols-10 gap-1 lg:max-w-[460px]">
            @foreach (range(Viewing::MIN_RATING, Viewing::MAX_RATING) as $score)
            <button
                type="button"
                wire:click="rate('{{ $viewer->value }}', {{ $score }})"
                aria-pressed="{{ $given === $score ? 'true' : 'false' }}"
                @class([
                    'flex h-10 items-center justify-center rounded-[10px] border text-[14px] font-semibold transition-colors',
                    'border-terracotta bg-terracotta text-white' => $given === $score,
                    'border-today-border bg-today text-today-ink' => $given !== null && $score < $given,
                    'border-field bg-surface text-ink' => $given === null || $score > $given,
                ])>{{ $score }}</button>
            @endforeach
        </div>
    </div>
    @endforeach
    @error('rating')
    <p role="alert" class="text-[13px] font-medium text-terracotta">{{ $message }}</p>
    @enderror
</x-games.card.section>
