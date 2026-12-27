@props(['keys'])

{{-- Three small buttons marking every quest of $keys (a JavaScript expression) as to do, done or skipped. --}}
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 overflow-hidden rounded-full border border-field bg-surface text-muted']) }}>
    <button type="button" x-on:click.stop="save({{ $keys }}, 'todo')" title="{{ __('Mark the whole sub-group as to do') }}" aria-label="{{ __('Mark the whole sub-group as to do') }}" class="flex h-8 w-9 items-center justify-center">
        <x-icon.quest-todo class="size-4" />
    </button>
    <button type="button" x-on:click.stop="save({{ $keys }}, 'done')" title="{{ __('Mark the whole sub-group as done') }}" aria-label="{{ __('Mark the whole sub-group as done') }}" class="flex h-8 w-9 items-center justify-center border-l border-field">
        <x-icon.check class="size-4" />
    </button>
    <button type="button" x-on:click.stop="save({{ $keys }}, 'skipped')" title="{{ __('Skip the whole sub-group') }}" aria-label="{{ __('Skip the whole sub-group') }}" class="flex h-8 w-9 items-center justify-center border-l border-field">
        <x-icon.quest-skip class="size-4" />
    </button>
</span>
