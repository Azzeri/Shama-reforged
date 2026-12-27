@props(['href'])

{{-- Dashed "add a relative" cell of the nearest-family view. --}}
<a href="{{ $href }}" wire:navigate {{ $attributes->merge(['class' => 'flex min-h-11 min-w-0 items-center gap-2 rounded-xl border border-dashed border-field px-3 py-2.5 text-muted']) }}>
    <x-icon.plus class="size-[18px]" />
    <span class="min-w-0 text-[15px]">{{ $slot }}</span>
</a>
