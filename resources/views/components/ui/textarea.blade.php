{{--
    Auto-growing textarea. The height is set inline by Alpine; wire:ignore.self
    keeps Livewire's re-render from stripping that style (the field used to
    collapse back to its rows whenever anything else on the form changed).
    The value itself is still synced by wire:model.
--}}
<textarea
    x-data
    wire:ignore.self
    x-init="$nextTick(() => { $el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 'px' })"
    x-on:input="$el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 'px'"
    {{ $attributes->merge(['class' => 'w-full border border-field bg-surface rounded-xl px-3 py-2.5 text-base text-ink placeholder:text-muted focus:outline-none focus:border-ink focus:ring-1 focus:ring-ink resize-none overflow-hidden']) }}
>{{ $slot }}</textarea>
