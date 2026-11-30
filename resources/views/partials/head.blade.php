<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
<meta name="apple-mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
<meta name="mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-title" content="Shama" />
<meta name="theme-color" content="#F7F3EC" media="(prefers-color-scheme: light)" data-color="#F7F3EC" data-media="(prefers-color-scheme: light)" />
<meta name="theme-color" content="#161310" media="(prefers-color-scheme: dark)" data-color="#161310" data-media="(prefers-color-scheme: dark)" />
<meta name="color-scheme" content="light dark" />

{{-- Dark mode before the first paint: follows the phone's setting (live), unless
     this device chose light or dark in Account › Appearance (localStorage "theme"). --}}
<script>
    (() => {
        const query = window.matchMedia('(prefers-color-scheme: dark)');
        const choice = () => {
            try {
                return localStorage.getItem('theme') || 'system';
            } catch {
                return 'system';
            }
        };
        const apply = () => {
            const theme = choice();
            const dark = theme === 'dark' || (theme === 'system' && query.matches);
            const root = document.documentElement;
            root.classList.toggle('dark', dark);
            root.style.colorScheme = theme === 'system' ? '' : theme;
            document.querySelectorAll('meta[name="theme-color"]').forEach((meta) => {
                meta.media = theme === 'system' ? meta.dataset.media : 'all';
                meta.content = theme === 'system' ? meta.dataset.color : (dark ? '#161310' : '#F7F3EC');
            });
        };
        window.setTheme = (theme) => {
            try {
                theme === 'system' ? localStorage.removeItem('theme') : localStorage.setItem('theme', theme);
            } catch {}
            apply();
        };
        window.currentTheme = choice;
        document.addEventListener('DOMContentLoaded', apply);
        apply();
        query.addEventListener('change', apply);
        document.addEventListener('livewire:navigated', apply);
    })();
</script>
<meta name="format-detection" content="telephone=no" />
<meta name="csrf-token" content="{{ csrf_token() }}" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Shama') : config('app.name', 'Shama') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
@include('partials.splash')
<link rel="manifest" href="/manifest.webmanifest">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
