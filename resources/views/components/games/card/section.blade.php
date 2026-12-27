@props(['title', 'hint' => null])

{{-- One section of the game card: a card with a heading, an optional hint beside it and an action slot. --}}
<section {{ $attributes->merge(['class' => 'space-y-3 rounded-[20px] border border-line bg-surface p-4']) }}>
    <div class="flex min-h-8 flex-wrap items-center justify-between gap-x-3 gap-y-1">
        <h2 class="font-fraunces text-[18px] font-semibold leading-tight text-ink">
            {{ $title }}
            @if ($hint)
            <span class="font-sans text-[13px] font-normal text-muted">· {{ $hint }}</span>
            @endif
        </h2>
        @isset($action)
        <div class="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-1">{{ $action }}</div>
        @endisset
    </div>
    {{ $slot }}
</section>
