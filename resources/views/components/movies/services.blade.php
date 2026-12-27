@props(['services' => []])

{{-- Mark of a title available in a subscribed service: the services' logos and names. --}}
@if ($services !== [])
<span {{ $attributes->merge(['class' => 'inline-flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[13px] font-semibold leading-snug text-forest']) }} title="{{ __('Available in your subscriptions') }}">
    @foreach ($services as $service)
    <span class="inline-flex items-center gap-1">
        @if (\App\Movies\Poster::url($service['logo'] ?? null, \App\Movies\Poster::THUMB))
        <img src="{{ \App\Movies\Poster::url($service['logo'], \App\Movies\Poster::THUMB) }}" alt="" loading="lazy" referrerpolicy="no-referrer" class="size-[18px] rounded-[5px]">
        @endif
        {{ $service['name'] }}
    </span>
    @endforeach
</span>
@endif
