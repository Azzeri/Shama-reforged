@props(['goal', 'first' => false, 'last' => false])

{{-- Row actions of a goal: move up / down and edit (delete lives in the edit sheet). --}}
@php
$button = 'flex size-9 items-center justify-center rounded-full border border-field bg-surface text-ink disabled:opacity-35 disabled:cursor-not-allowed';
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5']) }}>
    <button type="button" wire:click.stop="moveGoal(@js($goal['id']), -1)" @disabled($first) aria-label="{{ __('Move up: :name', ['name' => $goal['name']]) }}" class="{{ $button }}"><x-icon.chevron-up class="size-4" /></button>
    <button type="button" wire:click.stop="moveGoal(@js($goal['id']), 1)" @disabled($last) aria-label="{{ __('Move down: :name', ['name' => $goal['name']]) }}" class="{{ $button }}"><x-icon.chevron-down class="size-4" /></button>
    <button type="button" wire:click.stop="openGoal(@js($goal['id']))" aria-label="{{ __('Edit: :name', ['name' => $goal['name']]) }}" class="{{ $button }}"><x-icon.pencil class="size-4" /></button>
</span>
