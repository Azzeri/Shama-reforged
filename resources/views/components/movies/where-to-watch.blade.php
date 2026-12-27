@props(['title', 'subscribed' => []])

{{-- Where a title can be watched in the country, by kind; subscribed services stand out. --}}
@use('App\Movies\Poster')
@use('App\Movies\ProviderKind')
@php
$kinds = array_filter(ProviderKind::cases(), fn (ProviderKind $kind): bool => ($title->providers[$kind->value] ?? []) !== []);
@endphp
<x-games.card.section :title="__('Where to watch')" :hint="__('Poland')" {{ $attributes }}>
    @if ($kinds === [])
    <p class="text-[14px] text-muted">{{ __('Not available in any service right now.') }}</p>
    @else
    @foreach ($kinds as $kind)
    <div class="space-y-1.5" wire:key="kind-{{ $kind->value }}">
        <x-ui.section-label>{{ $kind->label() }}</x-ui.section-label>
        <ul class="flex flex-wrap gap-2">
            @foreach ($title->providers[$kind->value] as $service)
            @php($isOurs = $kind === ProviderKind::Subscription && in_array($service['id'] ?? null, $subscribed, true))
            <li @class(['inline-flex items-center gap-1.5 rounded-full border py-1 pl-1 pr-3 text-[13px] font-medium', 'border-sage bg-sage-light font-semibold text-forest' => $isOurs, 'border-line bg-surface text-ink' => ! $isOurs])>
                @if (Poster::url($service['logo'] ?? null, Poster::THUMB))
                <img src="{{ Poster::url($service['logo'], Poster::THUMB) }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="size-6 rounded-full">
                @else
                <span class="size-6 rounded-full bg-sand"></span>
                @endif
                {{ $service['name'] }}
            </li>
            @endforeach
        </ul>
    </div>
    @endforeach
    @endif
    <p class="text-[12px] text-faint">
        {{ __('Data: JustWatch') }}@if ($title->providers['link'] ?? null) · <a href="{{ $title->providers['link'] }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-terracotta">{{ __('see on TMDB') }}</a>@endif
    </p>
</x-games.card.section>
