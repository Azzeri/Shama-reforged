@props(['muted' => false])

{{-- Text button for secondary actions inside a section ("Edit", "Hide"). --}}
<button type="button" {{ $attributes->merge(['class' => 'inline-flex min-h-9 items-center text-[14px] font-semibold disabled:opacity-45 ' . ($muted ? 'text-muted' : 'text-terracotta')]) }}>{{ $slot }}</button>
