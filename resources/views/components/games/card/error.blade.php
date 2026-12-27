@props(['message' => null])

{{-- Message of a refused change or an unreachable outside service. --}}
@if ($message)
<div role="alert" {{ $attributes->merge(['class' => 'flex items-start gap-2 rounded-[14px] border border-today-border bg-today px-3.5 py-3 text-[14px] font-medium text-today-ink']) }}>
    <x-icon.alert class="mt-0.5 size-4 shrink-0" />
    <span class="min-w-0 flex-1">{{ $message }}</span>
    <button type="button" wire:click="$set('error', null)" aria-label="{{ __('Close') }}" class="-my-1 -mr-1 flex size-7 shrink-0 items-center justify-center"><x-icon.x class="size-3.5" /></button>
</div>
@endif
