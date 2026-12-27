@props(['goal', 'showName' => true])

{{-- Assessment of the chosen goal: sage when on track or reached, gold when too slow or overdue. --}}
@use('App\Dashboard\SavingsScreens\GoalStatusText')
@php
$tone = GoalStatusText::tone($goal['projection']['status']);
$classes = match ($tone) {
    GoalStatusText::TONE_GOOD => 'border-sage bg-sage-light',
    GoalStatusText::TONE_BAD => 'border-gold bg-gold-light',
    default => 'border-line bg-surface',
};
$eyebrow = match ($tone) {
    GoalStatusText::TONE_GOOD => 'text-forest',
    GoalStatusText::TONE_BAD => 'text-gold-dark',
    default => 'text-muted',
};
$detail = GoalStatusText::detail($goal);
@endphp
<section aria-label="{{ __('Goal status') }}" {{ $attributes->merge(['class' => 'flex flex-col gap-1.5 rounded-[20px] border px-5 py-4 ' . $classes]) }}>
    @if ($showName)
    <span class="text-[11px] font-semibold uppercase tracking-[0.09em] {{ $eyebrow }}">{{ $goal['name'] }}</span>
    @endif
    <span class="font-fraunces text-[20px] lg:text-[22px] font-semibold leading-tight text-ink">{{ GoalStatusText::title($goal['projection']) }}</span>
    @if ($detail !== '')
    <span class="text-[14px] leading-snug text-ink-soft">{{ $detail }}</span>
    @endif
</section>
