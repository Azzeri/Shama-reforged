@props(['current'])

{{-- Switch between the two main films screens: the library and the recommendations. --}}
@php
$screens = ['movies.index' => __('Library'), 'movies.recommendations' => __('Recommendations')];
@endphp
<nav aria-label="{{ __('Films and series') }}" {{ $attributes->merge(['class' => 'flex gap-1 rounded-[14px] bg-sand p-1 lg:max-w-[360px]']) }}>
    @foreach ($screens as $route => $label)
    <a
        href="{{ route($route) }}"
        wire:navigate
        @if ($current === $route) aria-current="page" @endif
        @class([
            'flex h-10 min-w-0 flex-1 items-center justify-center truncate rounded-[10px] px-2 text-[14px] font-medium transition-colors',
            'bg-surface font-semibold text-ink shadow-[0_1px_2px_rgba(31,27,22,0.12)]' => $current === $route,
            'text-muted' => $current !== $route,
        ])>{{ $label }}</a>
    @endforeach
</nav>
