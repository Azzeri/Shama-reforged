<?php

use App\Enums\Module;
use App\Models\Meal;
use App\Support\ShoppingList\ShoppingListCount;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::app')] class extends Component {
    #[Computed]
    public function hasMeals(): bool
    {
        return auth()->user()->hasModule(Module::Meals);
    }

    /**
     * Today's planned meals in the order of the day, each with its recipe names.
     *
     * @return Collection<int, array{label: string, recipes: string}>
     */
    #[Computed]
    public function todayMeals(): Collection
    {
        return Meal::query()
            ->whereDate(Meal::DATE_COLUMN, today())
            ->with('recipes:id,name')
            ->get()
            ->filter(fn (Meal $meal) => $meal->recipes->isNotEmpty())
            ->sortBy(fn (Meal $meal) => array_search($meal->type, Meal::TYPES, true))
            ->map(fn (Meal $meal) => [
                'label' => Meal::typeLabel($meal->type),
                'recipes' => $meal->recipes->pluck('name')->join(', '),
            ])
            ->values();
    }

    #[Computed]
    public function toBuy(): int
    {
        return ShoppingListCount::get();
    }

    /**
     * Module tiles: the ones the user can open, then the planned ones on their list.
     *
     * @return list<array{module: Module, href: ?string}>
     */
    #[Computed]
    public function tiles(): array
    {
        $user = auth()->user();
        $mine = array_filter(Module::cases(), fn (Module $module) => $user->hasModule($module));
        usort($mine, fn (Module $a, Module $b) => $b->isAvailable() <=> $a->isAvailable());

        return array_map(fn (Module $module) => [
            'module' => $module,
            'href' => $module->isAvailable() ? route($module->homeRoute()) : null,
        ], $mine);
    }
}; ?>

<section class="w-full space-y-5 lg:max-w-[1040px] lg:space-y-9 lg:px-6 lg:pt-5">
    <div class="flex items-center justify-between min-h-11 lg:hidden">
        <span class="flex items-center gap-2.5">
            <span class="flex size-9 items-center justify-center rounded-[9px] bg-terracotta overflow-hidden"><x-app-logo-icon class="size-7" /></span>
            <span class="font-fraunces text-[22px] font-semibold text-ink">Shama</span>
        </span>
        <a href="{{ route('profile.edit') }}" wire:navigate aria-label="{{ __('Account') }}" class="flex size-11 items-center justify-center rounded-full border border-field bg-surface text-ink">
            <x-icon.user class="size-5" />
        </a>
    </div>

    <div class="space-y-1.5">
        <h1 data-large-title class="font-fraunces text-[28px] lg:text-[32px] font-semibold leading-tight tracking-[-0.01em] text-ink">{{ __('Good morning, :name', ['name' => auth()->user()->name]) }}</h1>
        <p class="text-[15px] lg:text-base text-muted">{{ ucfirst(today()->locale(app()->getLocale())->isoFormat('dddd, D MMMM')) }}</p>
    </div>

    @if ($this->hasMeals)
    <div>
        <x-ui.eyebrow>{{ __('Today') }}</x-ui.eyebrow>
        <x-ui.card>
            @forelse ($this->todayMeals as $meal)
            <a href="{{ route('meals.day.edit', today()->toDateString()) }}" wire:navigate class="flex min-h-14 items-center gap-3 px-3.5 py-2 border-b border-divider">
                <x-icon.meals class="size-5 text-ink-soft" />
                <span class="flex-1 min-w-0">
                    <span class="block text-[13px] text-muted">{{ $meal['label'] }}</span>
                    <span class="block text-[15px] font-medium text-ink">{{ $meal['recipes'] }}</span>
                </span>
                <x-icon.chevron-right class="size-[18px] text-faint" />
            </a>
            @empty
            <a href="{{ route('meals.index') }}" wire:navigate class="flex min-h-14 items-center gap-3 px-3.5 py-2 border-b border-divider">
                <x-icon.meals class="size-5 text-ink-soft" />
                <span class="flex-1 min-w-0 text-[15px] font-medium text-ink">{{ __('Nothing planned for today') }}</span>
                <span class="text-[15px] font-semibold text-terracotta">{{ __('Plan') }}</span>
            </a>
            @endforelse
            <a href="{{ route('shopping-list.index') }}" wire:navigate class="flex min-h-14 items-center gap-3 px-3.5 py-2">
                <x-icon.cart class="size-5 text-ink-soft" />
                <span class="flex-1 min-w-0">
                    <span class="block text-[13px] text-muted">{{ __('Shopping') }}</span>
                    <span class="block text-[15px] font-medium text-ink">
                        @if ($this->toBuy > 0)
                        {{ trans_choice(':count item to buy|:count items to buy', $this->toBuy) }}
                        @else
                        {{ __('Everything is bought') }}
                        @endif
                    </span>
                </span>
                <x-icon.chevron-right class="size-[18px] text-faint" />
            </a>
        </x-ui.card>
    </div>
    @endif

    <div>
        <x-ui.eyebrow>{{ __('Modules') }}</x-ui.eyebrow>
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-3 lg:gap-4">
            @foreach ($this->tiles as $tile)
            @if ($tile['href'])
            <a href="{{ $tile['href'] }}" wire:navigate.hover class="flex min-h-[120px] flex-col gap-2.5 rounded-[20px] border border-line bg-surface p-3.5 lg:min-h-0 lg:flex-row lg:items-center lg:gap-3.5 lg:p-5">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-sand text-ink-soft lg:size-12"><x-dynamic-component :component="'icon.' . $tile['module']->icon()" class="size-[22px]" /></span>
                <span class="flex-1 min-w-0 text-[15px] lg:text-base font-semibold text-ink">{{ $tile['module']->label() }}</span>
                <x-icon.chevron-right class="hidden size-[18px] text-faint lg:block" />
            </a>
            @else
            <div class="flex min-h-[120px] flex-col gap-2.5 rounded-[20px] border border-dashed border-field p-3.5 lg:min-h-0 lg:flex-row lg:items-center lg:gap-3.5 lg:p-5">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-sand text-muted lg:size-12"><x-dynamic-component :component="'icon.' . $tile['module']->icon()" class="size-[22px]" /></span>
                <span class="flex-1 min-w-0">
                    <span class="block text-[15px] lg:text-base font-semibold text-ink-soft">{{ $tile['module']->label() }}</span>
                    <span class="block text-[13px] text-muted">{{ __('Coming soon') }}</span>
                </span>
            </div>
            @endif
            @endforeach
        </div>
    </div>
</section>
