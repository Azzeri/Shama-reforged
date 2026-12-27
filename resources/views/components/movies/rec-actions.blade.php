@props(['ref', 'canAdd' => true, 'scope' => '', 'then' => null])

{{--
    The decisions about a suggested title: add it as still ahead, add it as already watched, dismiss it.
    $scope prefixes the Livewire calls ("$parent." from a nested component); $then is an Alpine
    expression run after a choice (e.g. closing the panel the buttons are in).
--}}
@use('App\Movies\Shelf')
@php
$menus = [
    ['name' => 'add', 'label' => __('Add'), 'shelves' => Shelf::ahead(), 'button' => 'bg-terracotta pl-3.5 pr-2.5 text-white transition-colors hover:bg-terracotta-dark'],
    ['name' => 'watched', 'label' => __('Already watched'), 'shelves' => Shelf::behind(), 'button' => 'border border-field bg-surface pl-3 pr-2 text-ink'],
];
$after = $then ? '; ' . $then : '';
@endphp
<div {{ $attributes->merge(['class' => 'flex flex-wrap gap-1.5']) }}>
    @foreach ($menus as $menu)
    <div data-{{ $menu['name'] }}-menu x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.stop="open = false" class="relative">
        <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" @disabled(! $canAdd) class="inline-flex h-10 items-center gap-0.5 rounded-full text-[14px] font-semibold whitespace-nowrap disabled:opacity-45 {{ $menu['button'] }}">
            {{ $menu['label'] }}<x-icon.chevron-down class="size-4" />
        </button>
        <div x-show="open" style="display: none" role="menu" class="absolute bottom-full left-0 z-20 mb-1.5 w-max min-w-[190px] overflow-hidden rounded-[14px] border border-line bg-surface py-1 shadow-[0_12px_32px_rgba(31,27,22,0.18)]">
            @foreach ($menu['shelves'] as $shelf)
            <button type="button" role="menuitem" x-on:click="open = false{{ $after }}" wire:click="{{ $scope }}add('{{ $ref }}', '{{ $shelf->value }}')" class="flex min-h-11 w-full items-center px-3.5 text-left text-[14px] font-medium text-ink hover:bg-selected">{{ $shelf->label() }}</button>
            @endforeach
        </div>
    </div>
    @endforeach
    <button type="button" @if ($then) x-on:click="{{ $then }}" @endif wire:click="{{ $scope }}dismiss('{{ $ref }}')" wire:loading.attr="disabled" class="inline-flex h-10 items-center rounded-full border border-field bg-surface px-3 text-[14px] font-semibold whitespace-nowrap text-ink disabled:opacity-45">{{ __('Dismiss') }}</button>
</div>
