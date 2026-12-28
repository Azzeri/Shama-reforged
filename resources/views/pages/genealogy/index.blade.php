<?php

use App\Genealogy\Circle;
use App\Genealogy\FamilyGraph;
use App\Genealogy\FamilyTree;
use App\Genealogy\Layout\LineStyle;
use App\Genealogy\Layout\TreeDrawing;
use App\Genealogy\Layout\TreeLayout;
use App\Genealogy\ParentSlot;
use App\Genealogy\ParentSlots;
use App\Genealogy\PersonData;
use App\Genealogy\Relation;
use App\Genealogy\RuleViolation;
use App\Genealogy\Sex;
use App\Genealogy\TreeEvents;
use App\Models\Person;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::app')] class extends Component {
    public const ERROR_ME = 'me';

    private const SEARCH_LIMIT = 8;

    /** The person in focus (phone) or selected (desktop); nobody chosen means "me". */
    #[Url(as: 'osoba', history: true)]
    public ?int $personId = null;

    public string $search = '';

    public string $meGivenName = '';

    public string $meSurname = '';

    public string $meSex = '';

    public string $meBirth = '';

    public function mount(): void
    {
        $this->meGivenName = Str::before(auth()->user()->name, ' ');
        $this->meSurname = Str::contains(auth()->user()->name, ' ') ? Str::after(auth()->user()->name, ' ') : '';
    }

    public function render()
    {
        return $this->view()->title(__('Tree'));
    }

    /** @return Collection<int, Person> */
    #[Computed]
    public function people(): Collection
    {
        return app(FamilyTree::class)->people();
    }

    #[Computed]
    public function graph(): FamilyGraph
    {
        return app(FamilyTree::class)->graph();
    }

    #[Computed]
    public function me(): ?Person
    {
        return $this->people->first(fn (Person $person) => $person->is_me);
    }

    #[Computed]
    public function focus(): ?Person
    {
        return $this->people->get($this->personId ?? 0) ?? $this->me;
    }

    #[Computed]
    public function circle(): Circle
    {
        return Circle::around($this->graph, $this->people, $this->focus);
    }

    #[Computed]
    public function drawing(): TreeDrawing
    {
        return app(TreeLayout::class)->arrange($this->graph, $this->me?->id);
    }

    /**
     * People whose name contains the searched text.
     *
     * @return Collection<int, Person>
     */
    #[Computed]
    public function results(): Collection
    {
        $needle = Str::lower(trim($this->search));
        if ($needle === '') {
            return collect();
        }

        return $this->people
            ->filter(fn (Person $person) => ! $person->is_unknown
                && Str::contains(Str::lower($person->nameWithMaiden()), $needle))
            ->sortBy(fn (Person $person) => Str::lower($person->fullName()))
            ->take(self::SEARCH_LIMIT)
            ->values();
    }

    /**
     * What the focused person is for me, in a word: "ja", "ojciec", "żona"…
     */
    public function roleToMe(): ?string
    {
        if ($this->focus->is_me) {
            return __('me');
        }
        $role = Circle::around($this->graph, $this->people, $this->me)->roleFor($this->focus->id);

        return $role === null ? null : Str::lower($role);
    }

    /**
     * The places for a father and a mother the person still has free.
     */
    public function parentSlots(int $personId): ParentSlots
    {
        return ParentSlots::of($this->graph, $this->people, $personId);
    }

    /**
     * The free parent places an unknown placeholder would fill for its first child.
     *
     * @return list<ParentSlot>
     */
    public function slotsFilledBy(int $placeholderId): array
    {
        $childId = $this->graph->childrenOf($placeholderId)[0] ?? null;

        return $childId === null ? [] : $this->parentSlots($childId)->filledBy($placeholderId);
    }

    public function select(int $id): void
    {
        $this->personId = $this->people->has($id) ? $id : null;
    }

    #[On(TreeEvents::SELECT)]
    public function selectAndShow(int $id): void
    {
        $this->select($id);
        $this->search = '';
        $this->dispatch(TreeEvents::CENTRE, id: $this->focus->id);
    }

    public function backToMe(): void
    {
        $this->selectAndShow($this->me->id);
    }

    #[On(TreeEvents::CHANGED)]
    public function reread(): void
    {
        unset($this->people, $this->graph, $this->me, $this->focus, $this->circle, $this->drawing);
        if (! $this->people->has($this->personId ?? 0)) {
            $this->personId = null;
        }
    }

    public function createMe(): void
    {
        $this->resetErrorBag();

        try {
            app(FamilyTree::class)->createMe(PersonData::fromForm([
                'givenName' => $this->meGivenName,
                'surname' => $this->meSurname,
                'sex' => $this->meSex,
                'birth' => $this->meBirth,
            ]));
        } catch (RuleViolation $e) {
            $this->addError(self::ERROR_ME, $e->getMessage());

            return;
        }

        $this->reread();
    }

    /**
     * Address of the "new person" form opened from a person.
     */
    public function addUrl(Person $person, Relation $relation): string
    {
        return route('genealogy.create', ['osoba' => $person->id, 'relacja' => $relation->value]);
    }
}; ?>

@php
    $me = $this->me;
    $focus = $this->focus;
@endphp

<section class="w-full space-y-4 lg:space-y-5">
    @if ($me === null)
    <x-ui.page-header :title="__('Tree')" />

    <form wire:submit="createMe" class="space-y-4 lg:max-w-[480px]">
        <p class="text-[15px] text-muted">{{ __('The tree grows from you: start with yourself, then add parents, partners, children and siblings — as far as you like.') }}</p>
        <div class="grid grid-cols-2 gap-3">
            <label class="col-span-2 block">
                <x-ui.eyebrow>{{ __('First name') }}</x-ui.eyebrow>
                <x-ui.text-input wire:model="meGivenName" class="w-full" />
            </label>
            <label class="col-span-2 block">
                <x-ui.eyebrow>{{ __('Surname') }}</x-ui.eyebrow>
                <x-ui.text-input wire:model="meSurname" class="w-full" />
            </label>
            <div>
                <x-ui.eyebrow>{{ __('Sex') }}</x-ui.eyebrow>
                <x-ui.segmented model="meSex" :value="$meSex" :options="[Sex::Female->value => Sex::Female->label(), Sex::Male->value => Sex::Male->label()]" />
            </div>
            <label class="block">
                <x-ui.eyebrow>{{ __('Born') }}</x-ui.eyebrow>
                <x-ui.text-input wire:model="meBirth" inputmode="numeric" placeholder="{{ __('year or date') }}" class="w-full" />
            </label>
        </div>
        <x-ui.field-error :name="$this::ERROR_ME" />
        <x-ui.button type="submit">{{ __('Start the tree') }}</x-ui.button>
    </form>
    @else
    @php
        $circle = $this->circle;
        $drawing = $this->drawing;
        $known = $this->people->reject(fn ($person) => $person->is_unknown)->count();
        $pad = 40;
    @endphp

    {{-- Phone: one person and their nearest. --}}
    <div class="space-y-4 lg:hidden">
        <x-ui.page-header :title="__('Tree')">
            @unless ($focus->is_me)
            <x-ui.chip wire:click="backToMe">{{ __('Back to me') }}</x-ui.chip>
            @endunless
        </x-ui.page-header>

        <div class="relative">
            <x-ui.search-input wire:model.live.debounce.250ms="search" placeholder="{{ __('Search for a person…') }}" />
            @if (trim($search) !== '')
            <x-ui.card class="absolute inset-x-0 top-12 z-20 shadow-[0_12px_32px_rgba(31,27,22,0.16)]">
                @forelse ($this->results as $person)
                <button type="button" wire:key="phone-result-{{ $person->id }}" wire:click="selectAndShow({{ $person->id }})" class="flex min-h-12 w-full items-center gap-3 px-3.5 text-left @if (! $loop->first) border-t border-divider @endif">
                    <span class="min-w-0 flex-1 truncate text-[15px] font-medium text-ink">{{ $person->nameWithMaiden() }}</span>
                    <span class="shrink-0 text-[13px] text-muted">{{ $person->years() }}</span>
                </button>
                @empty
                <p class="px-3.5 py-3 text-[15px] text-muted">{{ __('Nobody with this name.') }}</p>
                @endforelse
            </x-ui.card>
            @endif
        </div>

        <section>
            <x-ui.eyebrow>{{ __('Parents') }}</x-ui.eyebrow>
            <div class="grid grid-cols-2 gap-2">
                @php $slots = $this->parentSlots($focus->id); @endphp
                @foreach ($circle->parents as $parent)
                @unless ($parent->is_unknown && $slots->holds($parent->id))
                <x-genealogy.mini wire:key="parent-{{ $parent->id }}" :person="$parent" :role="Relation::Parent->role($parent->sex)" :unknown-label="Relation::Parent->unknownRole($parent->sex)" />
                @endunless
                @endforeach
                @foreach ($slots->free() as $slot)
                <x-genealogy.add-cell wire:key="slot-{{ $slot->sex->value }}" :href="$slot->url()" class="{{ $slot->sex === Sex::Male ? 'order-first' : '' }}">{{ $slot->label() }}</x-genealogy.add-cell>
                @endforeach
            </div>
        </section>

        <div class="flex justify-center text-faint"><x-icon.chevron-down class="size-[18px]" /></div>

        <a href="{{ route('genealogy.person', $focus->id) }}" wire:navigate class="flex items-center gap-3 rounded-[20px] border-2 border-ink bg-surface px-4 py-3.5">
            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="font-fraunces text-[20px] font-semibold leading-tight text-ink">{{ $focus->fullName() }}</span>
                <span class="text-[15px] text-muted">{{ implode(' · ', array_filter([$focus->years(), $focus->place, $this->roleToMe()])) }}</span>
            </span>
            <span class="text-[15px] font-semibold text-terracotta">{{ __('Card') }}</span>
        </a>

        <section>
            <div class="mb-2 flex items-center justify-between">
                <x-ui.section-label>{{ __('Marriages') }}</x-ui.section-label>
                <a href="{{ $this->addUrl($focus, Relation::Partner) }}" wire:navigate class="inline-flex items-center gap-1 text-[13px] font-semibold text-terracotta"><x-icon.plus class="size-3.5" />{{ __('partner') }}</a>
            </div>
            @if ($circle->unions)
            <div class="grid gap-2 {{ count($circle->unions) > 1 ? 'grid-cols-2' : '' }}">
                @foreach ($circle->unions as $union)
                <x-genealogy.mini wire:key="union-{{ $union['partner']->id }}" :person="$union['partner']" :role="implode(' · ', array_filter([Circle::roleOf($union), Circle::yearsOf($union)]))" />
                @endforeach
            </div>
            @else
            <p class="text-[13px] text-muted">{{ __('No marriages written down.') }}</p>
            @endif
        </section>

        <section>
            <div class="mb-2 flex items-center justify-between">
                <x-ui.section-label>{{ __('Siblings') }}</x-ui.section-label>
                @if ($circle->siblings)
                <a href="{{ $this->addUrl($focus, Relation::Sibling) }}" wire:navigate class="inline-flex items-center gap-1 text-[13px] font-semibold text-terracotta"><x-icon.plus class="size-3.5" />{{ __('sibling') }}</a>
                @endif
            </div>
            @if ($circle->siblings)
            <div class="grid grid-cols-2 gap-2">
                @foreach ($circle->siblings as $sibling)
                <x-genealogy.mini wire:key="sibling-{{ $sibling->id }}" :person="$sibling" :role="Relation::Sibling->role($sibling->sex)" />
                @endforeach
            </div>
            @else
            <x-genealogy.add-cell :href="$this->addUrl($focus, Relation::Sibling)">{{ __('Add a sibling') }}</x-genealogy.add-cell>
            @endif
        </section>

        <div class="flex justify-center text-faint"><x-icon.chevron-down class="size-[18px]" /></div>

        <section>
            <div class="mb-2 flex items-center justify-between">
                <x-ui.section-label>{{ __('Children') }}</x-ui.section-label>
                <a href="{{ $this->addUrl($focus, Relation::Child) }}" wire:navigate class="inline-flex items-center gap-1 text-[13px] font-semibold text-terracotta"><x-icon.plus class="size-3.5" />{{ __('child') }}</a>
            </div>
            @if ($circle->children)
            <div class="grid grid-cols-2 gap-2">
                @foreach ($circle->children as $child)
                <x-genealogy.mini wire:key="child-{{ $child->id }}" :person="$child" :role="Relation::Child->role($child->sex)" />
                @endforeach
            </div>
            @else
            <p class="text-[13px] text-muted">{{ __('No children written down.') }}</p>
            @endif
        </section>
    </div>

    {{-- Desktop: the whole tree on a canvas, the chosen person in the side panel. --}}
    <div class="hidden gap-6 lg:flex lg:h-[calc(100dvh-4.75rem)]">
        <div class="flex min-w-0 flex-1 flex-col gap-5">
            <header class="flex items-center gap-3">
                <h1 data-large-title class="font-fraunces text-[32px] font-semibold leading-none tracking-[-0.01em] text-ink">{{ __('Tree') }}</h1>
                <div class="relative w-[260px]">
                    <x-ui.search-input wire:model.live.debounce.250ms="search" placeholder="{{ __('Search for a person…') }}" />
                    @if (trim($search) !== '')
                    <x-ui.card class="absolute inset-x-0 top-12 z-20 shadow-[0_12px_32px_rgba(31,27,22,0.16)]">
                        @forelse ($this->results as $person)
                        <button type="button" wire:key="result-{{ $person->id }}" wire:click="selectAndShow({{ $person->id }})" class="flex min-h-11 w-full items-center gap-3 px-3.5 text-left hover:bg-selected @if (! $loop->first) border-t border-divider @endif">
                            <span class="min-w-0 flex-1 truncate text-[15px] font-medium text-ink">{{ $person->nameWithMaiden() }}</span>
                            <span class="shrink-0 text-[13px] text-muted">{{ $person->years() }}</span>
                        </button>
                        @empty
                        <p class="px-3.5 py-3 text-[15px] text-muted">{{ __('Nobody with this name.') }}</p>
                        @endforelse
                    </x-ui.card>
                    @endif
                </div>
                <span class="flex-1"></span>
                <button type="button" wire:click="backToMe" class="inline-flex h-11 items-center rounded-[14px] border border-field bg-surface px-3.5 text-[15px] font-semibold text-ink">{{ __('Back to me') }}</button>
                <button type="button" x-on:click="$dispatch('genealogy-zoom', { factor: 1 / 1.25 })" aria-label="{{ __('Zoom out') }}" class="flex size-11 items-center justify-center rounded-[14px] border border-field bg-surface text-[18px] text-ink">−</button>
                <button type="button" x-on:click="$dispatch('genealogy-zoom', { factor: 1.25 })" aria-label="{{ __('Zoom in') }}" class="flex size-11 items-center justify-center rounded-[14px] border border-field bg-surface text-[18px] text-ink">+</button>
            </header>

            <div
                x-data="treeCanvas"
                data-focus="{{ $focus->id }}"
                x-on:wheel.prevent="wheel($event)"
                x-on:pointerdown="down($event)"
                x-on:pointermove.window="move($event)"
                x-on:pointerup.window="up()"
                x-on:pointercancel.window="up()"
                x-on:click.capture="swallow($event)"
                x-on:genealogy-zoom.window="zoom($event.detail.factor)"
                x-on:{{ TreeEvents::CENTRE }}.window="$nextTick(() => centre($event.detail.id))"
                x-bind:class="dragging ? 'cursor-grabbing' : 'cursor-grab'"
                class="relative min-h-0 flex-1 touch-none select-none overflow-hidden rounded-[20px] border border-line bg-field-bg">
                <div x-ref="tree" x-bind:style="{ transform: `translate(${x}px, ${y}px) scale(${scale})` }" class="absolute left-0 top-0 origin-top-left" style="width: {{ $drawing->width + 2 * $pad }}px; height: {{ $drawing->height + 2 * $pad }}px">
                    <svg width="{{ $drawing->width }}" height="{{ $drawing->height }}" viewBox="0 0 {{ $drawing->width }} {{ $drawing->height }}" aria-hidden="true" class="absolute overflow-visible text-field" style="left: {{ $pad }}px; top: {{ $pad }}px" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
                        @foreach ($drawing->lines as $line)
                        <path d="M{{ $line->x1 }} {{ $line->y1 }} L{{ $line->x2 }} {{ $line->y2 }}" @if ($line->style !== LineStyle::Solid) data-line="{{ $line->style->value }}" stroke-dasharray="{{ $line->style === LineStyle::Dashed ? '5 5' : '0.1 5' }}" class="text-ink-soft" @endif />
                        @endforeach
                        @foreach ($drawing->breaks as $break)
                        <g data-break class="text-ink-soft">
                            <rect x="{{ $break->x - 5 }}" y="{{ $break->y - 3 }}" width="10" height="6" stroke="none" class="fill-field-bg" />
                            <path d="M{{ $break->x - 5 }} {{ $break->y + 6 }} L{{ $break->x - 1 }} {{ $break->y - 6 }} M{{ $break->x + 1 }} {{ $break->y + 6 }} L{{ $break->x + 5 }} {{ $break->y - 6 }}" />
                        </g>
                        @endforeach
                        @foreach ($drawing->knots as $knot)
                        <circle cx="{{ $knot->x }}" cy="{{ $knot->y }}" r="9" class="fill-cream" />
                        <text x="{{ $knot->x }}" y="{{ $knot->y + 4 }}" text-anchor="middle" font-size="11" font-weight="600" stroke="none" class="fill-ink-soft">{{ $knot->number }}</text>
                        @endforeach
                    </svg>

                    @foreach ($drawing->people as $placed)
                    @php
                        $person = $this->people->get($placed->id);
                        $box = 'left: ' . ($placed->x + $pad) . 'px; top: ' . ($placed->y + $pad) . 'px; width: ' . TreeLayout::CARD_WIDTH . 'px; height: ' . TreeLayout::CARD_HEIGHT . 'px';
                        $selected = $person->id === $focus->id;
                    @endphp
                    @if ($person->is_unknown)
                    @php $filled = $this->slotsFilledBy($person->id); @endphp
                    @if (count($filled) > 1)
                    <div wire:key="box-{{ $person->id }}" data-person="{{ $person->id }}" style="{{ $box }}" class="absolute flex items-stretch rounded-xl border border-dashed border-field bg-field-bg text-muted">
                        @foreach ($filled as $slot)
                        <a href="{{ $slot->url() }}" wire:navigate draggable="false" class="flex min-w-0 flex-1 items-center justify-center gap-1 text-[15px] hover:text-terracotta @if (! $loop->first) border-l border-dashed border-field @endif">
                            <x-icon.plus class="size-4 shrink-0" />{{ $slot->label() }}
                        </a>
                        @endforeach
                    </div>
                    @else
                    <a wire:key="box-{{ $person->id }}" href="{{ $filled ? $filled[0]->url() : route('genealogy.edit', ['person' => $person->id]) }}" wire:navigate data-person="{{ $person->id }}" draggable="false" style="{{ $box }}" class="absolute flex items-center gap-2 rounded-xl border border-dashed border-field bg-field-bg px-3 text-muted hover:border-ink-soft">
                        <x-icon.plus class="size-[18px]" />
                        <span class="truncate text-[15px]">{{ $this->graph->childrenOf($person->id) ? Relation::Parent->unknownRole($filled ? $filled[0]->sex : $person->sex) : __('Unknown person') }}</span>
                    </a>
                    @endif
                    @else
                    <button wire:key="box-{{ $person->id }}" type="button" wire:click="select({{ $person->id }})" data-person="{{ $person->id }}" @if ($selected) aria-current="true" @endif style="{{ $box }}" @class([
                        'absolute flex flex-col justify-center gap-0.5 rounded-xl px-3 text-left',
                        'border-2 border-ink' => $person->is_me,
                        'border border-line' => ! $person->is_me,
                        'bg-selected shadow-[0_0_0_3px_var(--color-today-border)]' => $selected,
                        'bg-surface hover:border-ink-soft' => ! $selected,
                    ])>
                        <span class="line-clamp-2 w-full text-[15px] font-semibold leading-[1.2] text-ink">{{ $person->fullName() }}</span>
                        <span class="w-full truncate text-[13px] leading-tight text-muted">{{ $person->summary() ?: '—' }}</span>
                    </button>
                    @endif

                    @if (! $person->is_unknown && $this->graph->parentsOf($person->id) === [])
                    <div wire:key="grow-up-{{ $person->id }}" style="left: {{ $placed->x + $pad }}px; top: {{ $placed->y + $pad - 27 }}px; width: {{ TreeLayout::CARD_WIDTH }}px" class="absolute flex h-6 items-center justify-center gap-3 text-[13px] text-muted">
                        @foreach ($this->parentSlots($person->id)->free() as $slot)
                        <a href="{{ $slot->url() }}" wire:navigate draggable="false" class="flex items-center gap-0.5 hover:text-terracotta"><x-icon.plus class="size-3.5" />{{ Str::lower($slot->label()) }}</a>
                        @endforeach
                    </div>
                    @endif
                    @if (! $person->is_unknown && $this->graph->childrenOf($person->id) === [])
                    <a wire:key="grow-down-{{ $person->id }}" href="{{ $this->addUrl($person, Relation::Child) }}" wire:navigate draggable="false" style="left: {{ $placed->x + $pad }}px; top: {{ $placed->y + $pad + TreeLayout::CARD_HEIGHT + 3 }}px; width: {{ TreeLayout::CARD_WIDTH }}px" class="absolute flex h-6 items-center justify-center gap-1 text-[13px] text-muted hover:text-terracotta">
                        <x-icon.plus class="size-3.5" />{{ __('child') }}
                    </a>
                    @endif
                    @endforeach
                </div>
                <span class="pointer-events-none absolute right-3 top-2.5 rounded-full bg-field-bg/90 px-2 py-0.5 text-[13px] text-muted">{{ trans_choice(':count person|:count people', $known) }} · {{ trans_choice(':count generation|:count generations', $drawing->generations) }}</span>
                <span class="pointer-events-none absolute bottom-2.5 left-3 rounded-full bg-field-bg/90 px-2 py-0.5 text-[13px] text-muted">{{ __('Drag to move · the mouse wheel zooms · a circle with a number is a further marriage · a broken line is a divorce, a dotted one an unmarried couple') }}</span>
            </div>
        </div>

        <aside aria-label="{{ __('Selected person') }}" class="-mt-7 -mb-12 -mr-8 w-[320px] shrink-0 overflow-y-auto border-l border-line bg-surface px-5 py-6">
            <livewire:genealogy.person-card :person-id="$focus->id" :panel="true" :key="'panel-' . $focus->id" />
        </aside>
    </div>
    @endif
</section>
