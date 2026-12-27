@props(['title'])

{{-- Facts about a title: date, type, length, genres, who made it and who plays in it. --}}
@use('App\Movies\MediaType')
@php
$facts = array_filter([
    $title->release_date?->locale(app()->getLocale())->translatedFormat('j F Y'),
    $title->media_type->label(),
    $title->runtime ? __(':hours h :minutes min', ['hours' => intdiv($title->runtime, 60), 'minutes' => $title->runtime % 60]) : null,
    $title->seasons ? trans_choice(':count season|:count seasons', $title->seasons) : null,
    $title->episodes ? trans_choice(':count episode|:count episodes', $title->episodes) : null,
]);
$people = array_filter([
    ($title->media_type === MediaType::Series ? __('Created by') : __('Directed by')) => $title->directors ?? [],
    __('Cast') => $title->cast ?? [],
]);
@endphp
<div {{ $attributes->merge(['class' => 'space-y-1.5']) }}>
    <p class="text-[14px] text-ink-soft">{{ implode(' · ', $facts) }}</p>
    @if ($title->genres)
    <p class="text-[14px] text-muted">{{ implode(', ', $title->genres) }}</p>
    @endif
    @foreach ($people as $label => $names)
    <p class="text-[14px] leading-snug text-ink-soft"><span class="text-muted">{{ $label }}:</span> {{ implode(', ', $names) }}</p>
    @endforeach
</div>
