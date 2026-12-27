@props(['title'])

{{-- Badges of the shelves a library title stands on (two when the viewers differ). --}}
<span {{ $attributes->merge(['class' => 'flex flex-wrap gap-1.5']) }}>
    @foreach ($title->shelves() as $shelf)
    <x-ui.badge :tone="$shelf->tone()">{{ $shelf->label() }}</x-ui.badge>
    @endforeach
</span>
