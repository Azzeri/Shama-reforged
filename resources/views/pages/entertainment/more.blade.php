<?php

use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::app')] class extends Component {
    /**
     * @return list<array{route: string, icon: string, label: string}>
     */
    public function links(): array
    {
        return [
            ['route' => 'movies.index', 'icon' => 'film', 'label' => __('Films and series')],
            ['route' => 'recommendations.index', 'icon' => 'sparkle', 'label' => __('Recommendations')],
            ['route' => 'data-review.index', 'icon' => 'alert', 'label' => __('Data review')],
            ['route' => 'quests.index', 'icon' => 'project-tamriel', 'label' => __('Project Tamriel')],
        ];
    }
}; ?>

<section class="w-full space-y-4 lg:max-w-[720px]">
    <x-ui.page-header :title="__('More')" />

    <x-ui.card>
        @foreach ($this->links() as $link)
        <a href="{{ route($link['route']) }}" wire:navigate class="flex min-h-[52px] items-center gap-3 px-3.5 @if (! $loop->first) border-t border-divider @endif">
            <x-dynamic-component :component="'icon.' . $link['icon']" class="size-5 text-ink-soft" />
            <span class="flex-1 min-w-0 text-[15px] font-medium text-ink">{{ $link['label'] }}</span>
            <x-icon.chevron-right class="size-[18px] text-faint" />
        </a>
        @endforeach
    </x-ui.card>
</section>
