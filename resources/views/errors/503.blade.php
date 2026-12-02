{{--
    Maintenance break (deploy). Self-contained on purpose: `artisan down
    --render` stores it pre-rendered and it is also written to
    public/maintenance.html for nginx (`maintenance:page`), shown while PHP is
    restarting — so no Vite assets, which may be mid-build at that moment.
--}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#F7F3EC">
    <meta http-equiv="refresh" content="15">
    <title>{{ __('Maintenance break') }} · Shama</title>
    <style>
        :root { --bg: #F7F3EC; --ink: #1F1B16; --muted: rgba(43, 33, 24, .6); --accent: #B13F27; --line: rgba(43, 33, 24, .12); }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #1C1915; --ink: #F3EDE4; --muted: rgba(243, 237, 228, .6); --accent: #D9603F; --line: rgba(243, 237, 228, .14); }
        }
        html, body { margin: 0; height: 100%; background: var(--bg); color: var(--ink); }
        body {
            display: flex; align-items: center; justify-content: center; text-align: center;
            font-family: ui-sans-serif, system-ui, -apple-system, sans-serif;
            padding: env(safe-area-inset-top) 24px env(safe-area-inset-bottom);
            box-sizing: border-box;
        }
        main { max-width: 340px; }
        img { width: 72px; height: 72px; border-radius: 18px; }
        h1 { font-family: ui-serif, Georgia, serif; font-size: 24px; margin: 20px 0 8px; }
        p { margin: 0 0 24px; color: var(--muted); font-size: 15px; line-height: 1.45; }
        .spinner {
            width: 22px; height: 22px; margin: 0 auto 24px; border-radius: 50%;
            border: 3px solid var(--line); border-top-color: var(--accent);
            animation: spin 1s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .spinner { animation: none; } }
        button {
            border: 0; border-radius: 16px; padding: 14px 28px; background: var(--accent); color: #fff;
            font: inherit; font-weight: 800; font-size: 15px; cursor: pointer;
        }
    </style>
</head>
<body>
    <main>
        <img src="/icons/icon-192.png" alt="">
        <h1>{{ __('Maintenance break') }}</h1>
        <p>{{ __('We are updating the app. It will be back in a moment — this page refreshes by itself.') }}</p>
        <div class="spinner" aria-hidden="true"></div>
        <button type="button" onclick="location.reload()">{{ __('Try again') }}</button>
    </main>
</body>
</html>
