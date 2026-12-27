<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    @php
        $module = \App\Enums\Module::forPath('/' . ltrim(request()->path(), '/'));
        $showBottomNav = request()->routeIs(['recipes.index', 'meals.index', 'shopping-list.index', 'ingredients.index']);
    @endphp
    {{--
        Phone: the module's bottom nav on its main screens. Desktop (≥ lg): the module rail on
        every screen, plus the module's own menu on the screens of a module.
    --}}
    <body class="min-h-dvh bg-cream font-inter text-ink antialiased pt-[env(safe-area-inset-top)] lg:pt-0 lg:pb-8 {{ $module ? 'lg:pl-[304px]' : 'lg:pl-[88px]' }} {{ $showBottomNav ? 'pb-[calc(6rem+env(safe-area-inset-bottom))]' : 'pb-8' }}">
        <div class="max-w-xl mx-auto lg:max-w-[1440px] lg:mx-0">
            {{ $slot }}
        </div>

        @persist('side-nav')
        <x-side-nav />
        @endpersist

        @if ($showBottomNav && $module)
        @persist('bottom-nav')
        <x-bottom-nav :module="$module" />
        @endpersist
        @endif

        @fluxScripts
    </body>
</html>
