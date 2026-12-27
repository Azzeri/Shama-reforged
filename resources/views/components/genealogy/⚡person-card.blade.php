<?php

use App\Genealogy\Circle;
use App\Genealogy\FamilyTree;
use App\Genealogy\Relation;
use App\Genealogy\RuleViolation;
use App\Genealogy\Rules\HasFreeParentSlot;
use App\Genealogy\TreeEvents;
use App\Models\Person;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Everything about one person: data, notes edited in place, marriages, the nearest relatives
 * and the buttons that add a relative. On the phone it fills a screen of its own; on a desktop
 * it is the panel next to the tree ($panel), where choosing a relative selects them in the tree.
 */
new class extends Component {
    /** Marks links that should come back to the person's own screen. */
    public const RETURN_TO_CARD = 'karta';

    #[Locked]
    public int $personId;

    #[Locked]
    public bool $panel = false;

    public string $notes = '';

    public bool $notesSaved = false;

    public ?string $error = null;

    public function mount(): void
    {
        $this->notes = (string) $this->person?->notes;
    }

    #[Computed]
    public function person(): ?Person
    {
        return Person::query()->find($this->personId);
    }

    #[Computed]
    public function circle(): Circle
    {
        $tree = app(FamilyTree::class);

        return Circle::around($tree->graph(), $tree->people(), $this->person);
    }

    #[Computed]
    public function canAddParent(): bool
    {
        return app(HasFreeParentSlot::class)->isSatisfiedBy(app(FamilyTree::class)->graph(), $this->personId);
    }

    #[Computed]
    public function connectsOthers(): bool
    {
        return app(FamilyTree::class)->connectsOthers($this->person);
    }

    public function updatedNotes(): void
    {
        $this->notesSaved = false;
    }

    public function saveNotes(): void
    {
        app(FamilyTree::class)->saveNotes($this->person, $this->notes);
        $this->notesSaved = true;
    }

    public function delete(): void
    {
        try {
            app(FamilyTree::class)->delete($this->person);
        } catch (RuleViolation $e) {
            $this->error = $e->getMessage();

            return;
        }

        if ($this->panel) {
            $this->dispatch(TreeEvents::CHANGED);
        } else {
            $this->redirectRoute('genealogy.index', navigate: true);
        }
    }

    /**
     * Address of the "new person" form opened from this person.
     */
    public function addUrl(Relation $relation): string
    {
        return route('genealogy.create', array_filter([
            'osoba' => $this->personId,
            'relacja' => $relation->value,
            'powrot' => $this->panel ? null : self::RETURN_TO_CARD,
        ]));
    }

    public function editUrl(Person $person): string
    {
        return route('genealogy.edit', array_filter([
            'person' => $person->id,
            'powrot' => $this->panel ? null : self::RETURN_TO_CARD,
        ]));
    }
};
?>

@php
    $person = $this->person;
@endphp

<div class="space-y-4">
    @if ($person === null)
    <p class="text-[15px] text-muted">{{ __('This person is no longer in the tree.') }}</p>
    @else
    @php
        $circle = $this->circle;
        $relatives = [
            ...array_map(fn ($parent) => [$parent, Relation::Parent], $circle->parents),
            ...array_map(fn ($sibling) => [$sibling, Relation::Sibling], $circle->siblings),
            ...array_map(fn ($child) => [$child, Relation::Child], $circle->children),
        ];
        $rowClass = 'flex min-h-11 w-full items-center gap-3 text-left';
    @endphp

    @unless ($panel)
    <div class="flex items-center justify-between gap-3">
        <x-ui.back-button :href="route('genealogy.index', ['osoba' => $person->id])" :label="__('Tree')" />
        <a href="{{ $this->editUrl($person) }}" wire:navigate aria-label="{{ __('Edit') }}" class="flex size-11 items-center justify-center rounded-[14px] border border-field bg-surface text-ink"><x-icon.pencil class="size-[18px]" /></a>
    </div>
    @endunless

    <div class="flex items-start gap-2">
        <div class="flex min-w-0 flex-1 flex-col gap-1">
            @if ($panel)
            <h2 class="font-fraunces text-[20px] font-semibold leading-tight text-ink">{{ $person->fullName() }}</h2>
            @else
            <h1 data-large-title class="font-fraunces text-[28px] font-semibold leading-tight tracking-[-0.01em] text-ink">{{ $person->fullName() }}</h1>
            @endif
            <span class="text-[15px] text-muted">{{ implode(' · ', array_filter([$person->is_me ? __('me') : null, $person->maiden_name ? __('née :name', ['name' => $person->maiden_name]) : null, $person->facts()])) ?: __('No dates written down') }}</span>
        </div>
        @if ($panel)
        <a href="{{ $this->editUrl($person) }}" wire:navigate aria-label="{{ __('Edit') }}" class="flex size-11 shrink-0 items-center justify-center rounded-[14px] border border-field bg-surface text-ink"><x-icon.pencil class="size-[18px]" /></a>
        @endif
    </div>

    <section x-data="{ saved: @js((string) $person->notes) }">
        <x-ui.eyebrow>{{ __('Notes') }}</x-ui.eyebrow>
        <x-ui.textarea wire:model="notes" rows="4" placeholder="{{ __('Everything worth remembering') }}" aria-label="{{ __('Notes') }}" class="min-h-[120px] bg-field-bg! text-[15px]! leading-normal text-prose!" />
        <div x-show="$wire.notes !== saved" style="display: none" class="mt-2 flex items-center justify-end gap-2">
            <button type="button" x-on:click="$wire.notes = saved" class="h-10 rounded-full border border-field bg-surface px-4 text-[14px] font-semibold text-ink">{{ __('Cancel') }}</button>
            <button type="button" x-on:click="$wire.saveNotes().then(() => saved = $wire.notes)" class="h-10 rounded-full bg-terracotta px-4 text-[14px] font-semibold text-white">{{ __('Save') }}</button>
        </div>
        @if ($notesSaved)
        <p x-show="$wire.notes === saved" role="status" class="mt-1.5 text-[13px] text-forest">{{ __('Notes saved.') }}</p>
        @endif
    </section>

    @if ($circle->unions)
    <section>
        <x-ui.eyebrow>{{ __('Marriages') }}</x-ui.eyebrow>
        <x-ui.card class="px-3.5">
            @foreach ($circle->unions as $union)
            @php
                $details = implode(' · ', array_filter([
                    $union['ordinal'] === null ? Relation::Partner->role($union['partner']->sex) : __('Marriage no. :number', ['number' => $union['ordinal']]),
                    Circle::yearsOf($union),
                    $union['children'] === 0 ? __('no children') : trans_choice(':count child|:count children', $union['children']),
                ]));
            @endphp
            @if ($panel)
            <button type="button" wire:key="union-{{ $union['partner']->id }}" wire:click="$dispatch('{{ TreeEvents::SELECT }}', { id: {{ $union['partner']->id }} })" class="flex min-h-[52px] w-full items-center gap-3 py-1.5 text-left @if (! $loop->first) border-t border-divider @endif">
            @else
            <a wire:key="union-{{ $union['partner']->id }}" href="{{ route('genealogy.person', $union['partner']->id) }}" wire:navigate class="flex min-h-[52px] items-center gap-3 py-1.5 @if (! $loop->first) border-t border-divider @endif">
            @endif
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="text-[15px] font-semibold text-ink">{{ $union['partner']->nameWithMaiden() }}</span>
                    <span class="text-[13px] text-muted">{{ $details }}</span>
                </span>
                <x-icon.chevron-right class="size-[18px] text-faint" />
            @if ($panel) </button> @else </a> @endif
            @endforeach
        </x-ui.card>
    </section>
    @endif

    <section>
        <x-ui.eyebrow>{{ __('Nearest family') }}</x-ui.eyebrow>
        <x-ui.card class="px-3.5">
            @if ($circle->parents === [])
            <a href="{{ $this->addUrl(Relation::Parent) }}" wire:navigate class="{{ $rowClass }}">
                <span class="w-[76px] shrink-0 text-[13px] text-muted">{{ __('Parents') }}</span>
                <span class="min-w-0 flex-1 text-[15px] text-muted">{{ __('Unknown') }}</span>
                <span class="text-[15px] font-semibold text-terracotta">{{ __('Add') }}</span>
            </a>
            @endif
            @foreach ($relatives as [$relative, $relation])
            @php $divider = ($loop->first && $circle->parents !== []) ? '' : 'border-t border-divider'; @endphp
            @if ($relative->is_unknown)
            <a wire:key="relative-{{ $relative->id }}" href="{{ $this->editUrl($relative) }}" wire:navigate class="{{ $rowClass }} {{ $divider }}">
                <span class="w-[76px] shrink-0 text-[13px] text-muted">{{ $relation->role($relative->sex) }}</span>
                <span class="min-w-0 flex-1 text-[15px] text-muted">{{ $relation->unknownRole($relative->sex) }}</span>
                <span class="text-[15px] font-semibold text-terracotta">{{ __('Fill in') }}</span>
            </a>
            @else
            @if ($panel)
            <button type="button" wire:key="relative-{{ $relative->id }}" wire:click="$dispatch('{{ TreeEvents::SELECT }}', { id: {{ $relative->id }} })" class="{{ $rowClass }} {{ $divider }}">
            @else
            <a wire:key="relative-{{ $relative->id }}" href="{{ route('genealogy.person', $relative->id) }}" wire:navigate class="{{ $rowClass }} {{ $divider }}">
            @endif
                <span class="w-[76px] shrink-0 text-[13px] text-muted">{{ $relation->role($relative->sex) }}</span>
                <span class="min-w-0 flex-1 truncate text-[15px] font-medium text-ink">{{ $relative->fullName() }}</span>
                <x-icon.chevron-right class="size-[18px] text-faint" />
            @if ($panel) </button> @else </a> @endif
            @endif
            @endforeach
        </x-ui.card>
    </section>

    <section>
        <x-ui.eyebrow>{{ __('Add to this person') }}</x-ui.eyebrow>
        <div class="flex flex-wrap gap-2">
            @foreach (Relation::cases() as $relation)
            @if ($relation !== Relation::Parent || $this->canAddParent)
            <a href="{{ $this->addUrl($relation) }}" wire:navigate class="inline-flex h-9 items-center gap-1.5 rounded-full border border-dashed border-field px-3 text-[14px] font-medium text-ink-soft hover:border-ink-soft">
                <x-icon.plus class="size-4" />{{ $relation->label() }}
            </a>
            @endif
            @endforeach
        </div>
    </section>

    @unless ($person->is_me)
    <section x-data="{ confirming: false }" class="pt-1">
        <button type="button" x-show="! confirming" x-on:click="confirming = true" class="h-11 text-[15px] font-semibold text-terracotta">{{ __('Delete person') }}</button>
        <div x-show="confirming" style="display: none" class="space-y-2.5 rounded-[14px] bg-today px-3.5 py-3">
            <p class="text-[14px] font-medium text-today-ink">
                {{ $this->connectsOthers
                    ? __('“:name” connects other people in the tree. They will stay, but will no longer be connected through this person. Delete?', ['name' => $person->fullName()])
                    : __('Delete “:name”?', ['name' => $person->fullName()]) }}
            </p>
            <div class="flex justify-end gap-2">
                <button type="button" x-on:click="confirming = false" class="h-10 rounded-full border border-field bg-surface px-4 text-[14px] font-semibold text-ink">{{ __('No') }}</button>
                <button type="button" wire:click="delete" class="h-10 rounded-full bg-terracotta px-4 text-[14px] font-semibold text-white">{{ __('Delete') }}</button>
            </div>
        </div>
        @if ($error)
        <p role="alert" class="mt-2 text-[13px] text-terracotta">{{ $error }}</p>
        @endif
    </section>
    @endunless
    @endif
</div>
