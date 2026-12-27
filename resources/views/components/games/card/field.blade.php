@props(['label', 'required' => false, 'missing' => false])

{{-- Form field: label above the control; "missing" marks data the game database did not have. --}}
<label {{ $attributes->merge(['class' => 'block min-w-0']) }}>
    <span class="mb-1.5 block text-[13px] font-medium text-ink-soft">
        {{ $label }}@if ($required) <span aria-hidden="true">*</span>@endif
        @if ($missing)
        <span class="font-semibold text-gold-dark">· {{ __('not in the database') }}</span>
        @endif
    </span>
    {{ $slot }}
</label>
