@props(['chart', 'goal', 'compact' => false])

{{--
    Balance against the plan as inline SVG ($chart = App\Dashboard\SavingsScreens\BalanceChart).
    On narrow screens (`compact`) the amount axis drops the currency so the labels fit.
    Terracotta is the only data colour: solid = noted balances, dashed = forecast at the current pace.
    The plan of equal instalments and the goal level are muted reference lines. Pointing at (or tabbing
    to) a balance point sets the Alpine `tip` of the parent to "date: amount".
--}}
@use('App\Dashboard\SavingsScreens\Money')
@use('App\Dashboard\SavingsScreens\ScreenDate')
@php
$axisLabel = function (int $amount) use ($compact): string {
    $thousands = Money::thousands($amount);
    if ($amount === 0 || $thousands === null) {
        return Money::whole($amount);
    }

    return $compact ? __(':count k', ['count' => $thousands]) : __(':count k zł', ['count' => $thousands]);
};
$goalLabel = __('goal :amount', ['amount' => Money::whole($goal['targetAmount'])]);
@endphp
<svg viewBox="0 0 {{ $chart->width }} {{ $chart->height }}" role="img" aria-label="{{ __('Chart of the balance, the plan and the forecast') }}" {{ $attributes->merge(['class' => 'w-full h-auto select-none text-[11px]']) }}>
    @foreach ($chart->amountTicks as $tick)
    <line x1="{{ $chart->left }}" y1="{{ $tick['y'] }}" x2="{{ $chart->right }}" y2="{{ $tick['y'] }}" class="{{ $loop->first ? 'stroke-field' : 'stroke-divider' }}" stroke-width="1" />
    <text x="{{ $chart->left - 8 }}" y="{{ $tick['y'] + 4 }}" text-anchor="end" class="fill-muted">{{ $axisLabel($tick['amount']) }}</text>
    @endforeach

    @foreach ($chart->yearTicks as $tick)
    <line x1="{{ $tick['x'] }}" y1="{{ $chart->bottom }}" x2="{{ $tick['x'] }}" y2="{{ $chart->bottom + 5 }}" class="stroke-field" stroke-width="1" />
    <text x="{{ $tick['x'] }}" y="{{ $chart->bottom + 19 }}" text-anchor="middle" class="fill-muted">{{ $tick['year'] }}</text>
    @endforeach
    <text x="{{ $chart->left }}" y="{{ $chart->bottom + 19 }}" class="fill-muted">{{ ScreenDate::shortMonth($chart->fromDate) }}</text>
    <text x="{{ $chart->right }}" y="{{ $chart->bottom + 19 }}" text-anchor="end" class="fill-muted">{{ ScreenDate::shortMonth($chart->toDate) }}</text>

    <line x1="{{ $chart->left }}" y1="{{ $chart->targetY }}" x2="{{ $chart->right }}" y2="{{ $chart->targetY }}" class="stroke-faint" stroke-width="1.5" stroke-dasharray="5 5" />
    <text x="{{ $chart->left + 6 }}" y="{{ $chart->targetY - 6 }}" class="fill-ink-soft font-semibold stroke-surface" stroke-width="3" paint-order="stroke">{{ $goalLabel }}</text>

    <line x1="{{ $chart->plan['x1'] }}" y1="{{ $chart->plan['y1'] }}" x2="{{ $chart->plan['x2'] }}" y2="{{ $chart->plan['y2'] }}" class="stroke-muted" stroke-width="1.5" stroke-linecap="round" />

    @if ($chart->forecast)
    <line x1="{{ $chart->forecast['x1'] }}" y1="{{ $chart->forecast['y1'] }}" x2="{{ $chart->forecast['x2'] }}" y2="{{ $chart->forecast['y2'] }}" class="stroke-terracotta" stroke-width="2" stroke-dasharray="7 6" stroke-linecap="round" />
    @endif

    <polyline points="{{ $chart->polyline() }}" fill="none" class="stroke-terracotta" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />

    @foreach ($chart->points as $point)
    @php $pointLabel = ScreenDate::day($point['date']) . ': ' . Money::whole($point['balance']); @endphp
    <g tabindex="0" role="img" aria-label="{{ $pointLabel }}" class="cursor-pointer outline-none group"
        x-on:mouseenter="tip = @js($pointLabel)" x-on:focus="tip = @js($pointLabel)" x-on:click="tip = @js($pointLabel)"
        x-on:mouseleave="tip = ''" x-on:blur="tip = ''">
        <title>{{ $pointLabel }}</title>
        <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="12" fill="transparent" />
        <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="4" class="fill-terracotta stroke-surface group-hover:stroke-terracotta group-focus:stroke-terracotta" stroke-width="2" />
    </g>
    @endforeach
</svg>
