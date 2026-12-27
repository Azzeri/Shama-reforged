@php
use App\Enums\Module;

$modules = auth()->user()?->openModules() ?? [];
$rail = [
    ['href' => route('home'), 'paths' => ['/'], 'icon' => 'start', 'label' => __('Start')],
    ...array_map(fn (Module $module) => [
        'href' => route($module->homeRoute()),
        'paths' => $module->paths(),
        'icon' => $module->icon(),
        'label' => $module->label(),
    ], $modules),
];
$account = ['href' => route('profile.edit'), 'paths' => ['/settings'], 'icon' => 'user', 'label' => __('Account')];

$currentPath = '/' . ltrim(request()->path(), '/');
$isActive = fn (array $paths) => collect($paths)->contains(fn ($p) => $currentPath === $p || str_starts_with($currentPath, $p . '/'));
@endphp

{{--
    Desktop (≥ lg) navigation; replaces the bottom nav. A narrow rail switches
    between the hub and the modules and is always there; next to it stands the
    menu of the module the current screen belongs to. Both are persisted across
    wire:navigate visits, so the active items and the visible module menu are
    tracked client-side from the URL.
--}}
<div
    x-data="{
        path: window.location.pathname,
        isActive(paths) {
            return paths.some((p) => this.path === p || this.path.startsWith(p + '/'));
        },
    }"
    x-on:livewire:navigated.window="path = window.location.pathname"
    class="hidden lg:block select-none">
    <aside
        aria-label="{{ __('Modules') }}"
        class="fixed inset-y-0 left-0 z-40 flex w-[88px] flex-col items-center gap-1 border-r border-nav-line bg-nav px-2 pt-5 pb-4">
        <a href="{{ route('home') }}" wire:navigate data-nav-root aria-label="Shama" class="mb-3 flex size-10 items-center justify-center rounded-[9px] bg-terracotta overflow-hidden">
            <x-app-logo-icon class="size-8" />
        </a>

        @foreach ([...$rail, null, $account] as $item)
        @if ($item === null)
        <div class="flex-1"></div>
        @continue
        @endif
        <a
            href="{{ $item['href'] }}"
            wire:navigate.hover
            data-nav-root
            x-on:click="path = new URL($el.href).pathname"
            @if ($isActive($item['paths'])) data-active aria-current="page" @endif
            x-bind:data-active="isActive({{ Js::from($item['paths']) }})"
            x-bind:aria-current="isActive({{ Js::from($item['paths']) }}) ? 'page' : null"
            class="flex h-14 w-[72px] flex-col items-center justify-center gap-1 rounded-[14px] text-nav-icon font-medium hover:bg-ink/5 data-active:bg-ink data-active:text-on-ink data-active:font-semibold">
            <x-dynamic-component :component="'icon.' . $item['icon']" class="size-[22px]" />
            <span class="text-[11px] truncate max-w-full px-1">{{ $item['label'] }}</span>
        </a>
        @endforeach
    </aside>

    @foreach ($modules as $module)
    <aside
        aria-label="{{ $module->label() }}"
        @if (! $isActive($module->paths())) style="display: none" @endif
        x-show="isActive({{ Js::from($module->paths()) }})"
        class="fixed inset-y-0 left-[88px] z-40 flex w-[216px] flex-col gap-0.5 border-r border-nav-line bg-nav px-3 pt-6 pb-5">
        <span class="mb-3.5 px-3 font-fraunces text-[22px] font-semibold text-ink">{{ $module->label() }}</span>

        @foreach ($module->menu() as $item)
        <a
            href="{{ route($item['route']) }}"
            wire:navigate.hover
            data-nav-root
            x-on:click="path = new URL($el.href).pathname"
            @if ($isActive($item['paths'])) data-active aria-current="page" @endif
            x-bind:data-active="isActive({{ Js::from($item['paths']) }})"
            x-bind:aria-current="isActive({{ Js::from($item['paths']) }}) ? 'page' : null"
            class="group flex h-11 items-center gap-3 rounded-xl px-3 text-[15px] font-medium text-ink hover:bg-ink/5 data-active:bg-ink data-active:text-on-ink data-active:font-semibold">
            <x-dynamic-component :component="'icon.' . $item['icon']" class="size-5 text-nav-icon group-data-active:text-on-ink" />
            {{ $item['label'] }}
        </a>
        @endforeach
    </aside>
    @endforeach
</div>
