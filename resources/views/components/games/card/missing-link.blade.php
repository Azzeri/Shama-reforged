@props(['missing' => []])

{{-- "Missing: …" link to the data review. $missing comes from CardFacts::missing(). --}}
@if ($missing !== [])
<a href="{{ route('data-review.index') }}" wire:navigate {{ $attributes->merge(['class' => 'inline-flex min-h-9 items-center gap-1.5 text-[14px] font-semibold text-gold-dark']) }}>
    <x-icon.alert class="size-4 shrink-0" />{{ __('Missing: :fields', ['fields' => implode(', ', $missing)]) }}
</a>
@endif
