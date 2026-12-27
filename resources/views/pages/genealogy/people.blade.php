<?php

use App\Models\Person;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::app')] class extends Component {
    #[Url(as: 'szukaj')]
    public string $search = '';

    public function render()
    {
        return $this->view()->title(__('People'));
    }

    /**
     * Everybody with a name, by surname then first name, narrowed down by the search.
     *
     * @return Collection<int, Person>
     */
    #[Computed]
    public function people(): Collection
    {
        $needle = Str::lower(trim($this->search));

        return Person::query()->where('is_unknown', false)->get()
            ->filter(fn (Person $person) => $needle === ''
                || Str::contains(Str::lower($person->nameWithMaiden()), $needle))
            ->sortBy(fn (Person $person) => Str::lower($person->surname.' '.$person->given_name), SORT_LOCALE_STRING)
            ->values();
    }
}; ?>

<section class="w-full space-y-4 lg:max-w-[720px]">
    <x-ui.page-header :title="__('People')">
        <span class="text-[13px] text-muted">{{ trans_choice(':count person|:count people', $this->people->count()) }}</span>
    </x-ui.page-header>

    <x-ui.search-input wire:model.live.debounce.250ms="search" placeholder="{{ __('Search for a person…') }}" />

    @if ($this->people->isEmpty())
    <p class="text-[15px] text-muted">{{ trim($search) === '' ? __('Nobody in the tree yet.') : __('Nobody with this name.') }}</p>
    @else
    <x-ui.card>
        @foreach ($this->people as $person)
        <a wire:key="person-{{ $person->id }}" href="{{ route('genealogy.index', ['osoba' => $person->id]) }}" wire:navigate class="flex min-h-[52px] items-center gap-3 px-3.5 py-1.5 @if (! $loop->first) border-t border-divider @endif">
            <span class="flex min-w-0 flex-1 flex-col">
                <span class="truncate text-[15px] font-medium text-ink">{{ trim($person->surname.' '.$person->given_name) }}@if ($person->maiden_name) <span class="font-normal text-muted">{{ __('née :name', ['name' => $person->maiden_name]) }}</span>@endif</span>
                @if ($person->is_me || $person->years() !== '')
                <span class="text-[13px] text-muted">{{ implode(' · ', array_filter([$person->is_me ? __('me') : null, $person->years()])) }}</span>
                @endif
            </span>
            <x-icon.chevron-right class="size-[18px] text-faint" />
        </a>
        @endforeach
    </x-ui.card>
    @endif
</section>
