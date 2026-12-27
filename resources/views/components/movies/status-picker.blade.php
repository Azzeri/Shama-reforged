@props(['title'])

{{-- Status of a library title, saved at once: one-tap presets (wire:click="preset") and each viewer alone ("setState"). --}}
@use('App\Movies\Shelf')
@use('App\Movies\Viewer')
@use('App\Movies\ViewerState')
@php
$shelves = $title->shelves();
$states = ['' => '—', ViewerState::Wants->value => ViewerState::Wants->label(), ViewerState::Watched->value => ViewerState::Watched->label()];
@endphp
<x-games.card.section :title="__('Status')" {{ $attributes }}>
    <div role="group" aria-label="{{ __('Status') }}" class="flex flex-wrap gap-2">
        @foreach (Shelf::cases() as $option)
        <x-ui.chip :active="$shelves === [$option]" wire:click="preset('{{ $option->value }}')">{{ $option->label() }}</x-ui.chip>
        @endforeach
    </div>
    <div class="space-y-2 border-t border-divider pt-3">
        @foreach (Viewer::cases() as $viewer)
        <div class="flex items-center gap-3" wire:key="state-{{ $viewer->value }}">
            <span class="w-[72px] shrink-0 truncate text-[14px] font-medium text-ink-soft">{{ $viewer->label() }}</span>
            <x-ui.segmented class="min-w-0 flex-1 lg:max-w-[420px]">
                @foreach ($states as $value => $label)
                <x-games.card.seg-button :active="($title->state($viewer)?->value ?? '') === $value" wire:click="setState('{{ $viewer->value }}', '{{ $value }}')">{{ $label }}</x-games.card.seg-button>
                @endforeach
            </x-ui.segmented>
        </div>
        @endforeach
    </div>
</x-games.card.section>
