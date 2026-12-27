<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<body style="margin:0;padding:24px;background:#f6f1e7;font-family:Helvetica,Arial,sans-serif;color:#1f1b16;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e6dfd0;border-radius:20px;padding:24px;">
        <h1 style="margin:0 0 6px;font-family:Georgia,serif;font-size:22px;">{{ __('New in your subscriptions') }}</h1>
        <p style="margin:0 0 16px;font-size:14px;color:#6b6257;">{{ __('Titles waiting in the library that you can now watch in a subscription:') }}</p>
        @foreach ($titles as $item)
        <p style="margin:0;padding:10px 0;border-top:1px solid #efe9dc;font-size:15px;">
            <a href="{{ $item['url'] }}" style="color:#1f1b16;font-weight:bold;text-decoration:none;">{{ $item['title'] }}</a>@if ($item['year']) <span style="color:#6b6257;">({{ $item['year'] }})</span>@endif
            <br><span style="font-size:14px;color:#3f6b4f;">{{ implode(', ', $item['services']) }}</span>
        </p>
        @endforeach
        <p style="margin:16px 0 0;font-size:12px;color:#6b6257;">{{ __('Where-to-watch data: JustWatch, through TMDB.') }}</p>
    </div>
</body>
</html>
