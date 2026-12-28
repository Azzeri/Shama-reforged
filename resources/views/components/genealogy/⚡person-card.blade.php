<?php

use App\Genealogy\Circle;
use App\Genealogy\FamilyTree;
use App\Genealogy\LifeDate;
use App\Genealogy\MarriageStatus;
use App\Genealogy\MarriageYears;
use App\Genealogy\ParentSlots;
use App\Genealogy\PersonData;
use App\Genealogy\Relation;
use App\Genealogy\RuleViolation;
use App\Genealogy\Sex;
use App\Models\Marriage;
use App\Genealogy\TreeEvents;
use App\Models\Person;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Everything about one person: data, notes and the years and kind of every marriage, all edited
 * in place, the nearest relatives and the buttons that add a relative. On the phone it fills a screen of its own; on a desktop
 * it is the panel next to the tree ($panel), where choosing a relative selects them in the tree.
 */
new class extends Component {
    /** Marks links that should come back to the person's own screen. */
    public const RETURN_TO_CARD = 'karta';

    public const ERROR_FORM = 'form';

    public const ERROR_YEARS = 'years';

    #[Locked]
    public int $personId;

    #[Locked]
    public bool $panel = false;

    public string $notes = '';

    public bool $notesSaved = false;

    public ?string $error = null;

    /** Whether the person's data is being changed in place. */
    public bool $editing = false;

    public string $sex = '';

    public string $givenName = '';

    public string $surname = '';

    public string $maidenName = '';

    public string $birth = '';

    public string $death = '';

    public string $place = '';

    /** @var array<int, array{start: string, end: string}> years of the person's marriages, by marriage id */
    public array $years = [];

    public function mount(): void
    {
        $this->notes = (string) $this->person?->notes;
        foreach (app(FamilyTree::class)->graph()->marriagesOf($this->personId) as $edge) {
            $this->years[$edge->id] = ['start' => (string) $edge->startYear, 'end' => (string) $edge->endYear];
        }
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
    public function parentSlots(): ParentSlots
    {
        $tree = app(FamilyTree::class);

        return ParentSlots::of($tree->graph(), $tree->people(), $this->personId);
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

    /**
     * Opens the person's data for changing in place.
     */
    public function edit(): void
    {
        $person = $this->person;
        $this->resetErrorBag(self::ERROR_FORM);
        $this->sex = $person->sex->value ?? '';
        $this->givenName = (string) $person->given_name;
        $this->surname = (string) $person->surname;
        $this->maidenName = (string) $person->maiden_name;
        $this->birth = $person->birth === null ? '' : LifeDate::display($person->birth);
        $this->death = $person->death === null ? '' : LifeDate::display($person->death);
        $this->place = (string) $person->place;
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->resetErrorBag(self::ERROR_FORM);
        $this->editing = false;
    }

    public function save(): void
    {
        $this->resetErrorBag(self::ERROR_FORM);

        try {
            app(FamilyTree::class)->update($this->person, PersonData::fromForm([
                ...$this->only(['sex', 'givenName', 'surname', 'maidenName', 'birth', 'death', 'place']),
                'notes' => $this->person->notes,
            ]));
        } catch (RuleViolation $e) {
            $this->addError(self::ERROR_FORM, $e->getMessage());

            return;
        }

        $this->editing = false;
        $this->dispatch(TreeEvents::CHANGED);
    }

    /**
     * Saves the years typed next to one of the person's marriages.
     */
    public function saveYears(int $marriageId): void
    {
        $marriage = $this->marriage($marriageId);
        $this->resetErrorBag(self::ERROR_YEARS.'.'.$marriageId);
        if ($marriage === null) {
            return;
        }

        try {
            $years = MarriageYears::fromForm(
                $this->years[$marriageId]['start'] ?? null,
                $this->years[$marriageId]['end'] ?? null,
            );
        } catch (RuleViolation $e) {
            $this->addError(self::ERROR_YEARS.'.'.$marriageId, $e->getMessage());

            return;
        }

        app(FamilyTree::class)->changeYears($marriage, $years);
        $this->dispatch(TreeEvents::CHANGED);
    }

    /**
     * Says what kind of couple the person and a partner are.
     */
    public function setStatus(int $marriageId, string $status): void
    {
        $marriage = $this->marriage($marriageId);
        $chosen = MarriageStatus::tryFrom($status);
        if ($marriage === null || $chosen === null) {
            return;
        }

        app(FamilyTree::class)->changeStatus($marriage, $chosen);
        $this->dispatch(TreeEvents::CHANGED);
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

    /**
     * One of the person's own marriages, or nothing for anybody else's.
     */
    private function marriage(int $marriageId): ?Marriage
    {
        $own = array_map(
            fn ($edge) => $edge->id,
            app(FamilyTree::class)->graph()->marriagesOf($this->personId),
        );

        return in_array($marriageId, $own, true) ? Marriage::query()->find($marriageId) : null;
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
        $slots = $this->parentSlots;
        $return = $panel ? null : $this::RETURN_TO_CARD;
        $fatherFirst = fn (array $a, array $b) => ($b[0]->sex === Sex::Male) <=> ($a[0]->sex === Sex::Male);
        $parents = [
            ...array_map(fn ($parent) => [$parent, Relation::Parent], array_filter($circle->parents, fn ($parent) => ! $parent->is_unknown)),
            ...array_map(fn ($slot) => [$slot, null], $slots->free()),
        ];
        usort($parents, $fatherFirst);
        $relatives = [
            ...$parents,
            ...array_map(fn ($parent) => [$parent, Relation::Parent], array_filter($circle->parents, fn ($parent) => $parent->is_unknown && ! $slots->holds($parent->id))),
            ...array_map(fn ($sibling) => [$sibling, Relation::Sibling], $circle->siblings),
            ...array_map(fn ($child) => [$child, Relation::Child], $circle->children),
        ];
        $rowClass = 'flex min-h-11 w-full items-center gap-3 text-left';
    @endphp

    @unless ($panel)
    <div class="flex items-center justify-between gap-3">
        <x-ui.back-button :href="route('genealogy.index', ['osoba' => $person->id])" :label="__('Tree')" />
        @unless ($editing)
        <button type="button" wire:click="edit" aria-label="{{ __('Edit') }}" class="flex size-11 items-center justify-center rounded-[14px] border border-field bg-surface text-ink"><x-icon.pencil class="size-[18px]" /></button>
        @endunless
    </div>
    @endunless

    @if ($editing)
    <form wire:submit="save" x-on:keydown.escape.prevent="$wire.cancel()" class="space-y-3">
        <x-genealogy.fields :sex="$sex" focus />
        <x-ui.field-error :name="$this::ERROR_FORM" />
        <div class="flex items-center gap-2">
            <a href="{{ $this->editUrl($person) }}" wire:navigate class="mr-auto text-[13px] font-medium text-muted underline underline-offset-2 hover:text-ink">{{ __('Full form') }}</a>
            <button type="button" wire:click="cancel" class="h-10 rounded-full border border-field bg-surface px-4 text-[14px] font-semibold text-ink">{{ __('Cancel') }}</button>
            <button type="submit" wire:loading.attr="disabled" wire:target="save" class="h-10 rounded-full bg-terracotta px-4 text-[14px] font-semibold text-white disabled:opacity-45">{{ __('Save') }}</button>
        </div>
    </form>
    @else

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
        <button type="button" wire:click="edit" aria-label="{{ __('Edit') }}" class="flex size-11 shrink-0 items-center justify-center rounded-[14px] border border-field bg-surface text-ink"><x-icon.pencil class="size-[18px]" /></button>
        @endif
    </div>
    @endif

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
                $status = $union['status'];
                $details = implode(' · ', array_filter([
                    $status === MarriageStatus::Married ? __('Marriage no. :number', ['number' => $union['ordinal']]) : Circle::roleOf($union),
                    Circle::yearsOf($union),
                    $union['children'] === 0 ? __('no children') : trans_choice(':count child|:count children', $union['children']),
                ]));
                $endShown = $status?->hasEnded() || $union['end'] !== null;
            @endphp
            <div wire:key="union-{{ $union['partner']->id }}" class="py-1.5 @if (! $loop->first) border-t border-divider @endif">
                @if ($panel)
                <button type="button" wire:click="$dispatch('{{ TreeEvents::SELECT }}', { id: {{ $union['partner']->id }} })" class="flex min-h-[52px] w-full items-center gap-3 text-left">
                @else
                <a href="{{ route('genealogy.person', $union['partner']->id) }}" wire:navigate class="flex min-h-[52px] items-center gap-3">
                @endif
                    <span class="flex min-w-0 flex-1 flex-col">
                        <span class="text-[15px] font-semibold text-ink">{{ $union['partner']->nameWithMaiden() }}</span>
                        <span class="text-[13px] text-muted">{{ $details }}</span>
                    </span>
                    <x-icon.chevron-right class="size-[18px] text-faint" />
                @if ($panel) </button> @else </a> @endif
                @if ($union['id'] !== null)
                <div class="space-y-2 pb-1.5">
                    <div role="radiogroup" aria-label="{{ __('Kind of couple') }}" class="flex gap-1 rounded-[12px] bg-sand p-1">
                        @foreach (MarriageStatus::cases() as $case)
                        <button type="button" role="radio" aria-checked="{{ $status === $case ? 'true' : 'false' }}" wire:click="setStatus({{ $union['id'] }}, '{{ $case->value }}')" @class([
                            'h-8 flex-auto rounded-[8px] px-1.5 text-[13px] font-medium transition-colors',
                            'bg-surface font-semibold text-ink shadow-[0_1px_2px_rgba(31,27,22,0.12)]' => $status === $case,
                            'text-muted' => $status !== $case,
                        ])>{{ $case->label() }}</button>
                        @endforeach
                    </div>
                    <div class="flex items-center gap-2 text-[13px] text-muted">
                        <x-ui.text-input wire:model="years.{{ $union['id'] }}.start" x-on:change="$wire.saveYears({{ $union['id'] }})" x-on:keydown.enter.prevent="$el.blur()" inputmode="numeric" maxlength="4" placeholder="{{ $status === MarriageStatus::Partners ? __('since') : __('wedding') }}" aria-label="{{ $status === MarriageStatus::Partners ? __('Together since') : __('Wedding') }}" class="h-9! w-[84px] px-2! text-center" />
                        @if ($endShown)
                        <span aria-hidden="true">–</span>
                        <x-ui.text-input wire:model="years.{{ $union['id'] }}.end" x-on:change="$wire.saveYears({{ $union['id'] }})" x-on:keydown.enter.prevent="$el.blur()" inputmode="numeric" maxlength="4" placeholder="{{ $status === MarriageStatus::Divorced ? __('divorce') : __('end') }}" aria-label="{{ $status === MarriageStatus::Divorced ? __('Divorce') : __('End of the marriage') }}" class="h-9! w-[84px] px-2! text-center" />
                        @endif
                    </div>
                    <x-ui.field-error :name="$this::ERROR_YEARS . '.' . $union['id']" />
                </div>
                @endif
            </div>
            @endforeach
        </x-ui.card>
    </section>
    @endif

    <section>
        <x-ui.eyebrow>{{ __('Nearest family') }}</x-ui.eyebrow>
        <x-ui.card class="px-3.5">
            @foreach ($relatives as [$relative, $relation])
            @php $divider = $loop->first ? '' : 'border-t border-divider'; @endphp
            @if ($relation === null)
            <a wire:key="slot-{{ $relative->sex->value }}" href="{{ $relative->url($return) }}" wire:navigate class="{{ $rowClass }} {{ $divider }}">
                <span class="w-[76px] shrink-0 text-[13px] text-muted">{{ $relative->label() }}</span>
                <span class="min-w-0 flex-1 truncate text-[15px] text-muted">{{ $relative->sex === Sex::Male ? __('unknown (he)') : __('unknown (she)') }}</span>
                <span class="text-[15px] font-semibold text-terracotta">{{ $relative->placeholderId === null ? __('Add') : __('Fill in') }}</span>
            </a>
            @continue
            @endif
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
            @foreach ($slots->free() as $slot)
            <a href="{{ $slot->url($return) }}" wire:navigate class="inline-flex h-9 items-center gap-1.5 rounded-full border border-dashed border-field px-3 text-[14px] font-medium text-ink-soft hover:border-ink-soft">
                <x-icon.plus class="size-4" />{{ $slot->label() }}
            </a>
            @endforeach
            @foreach (Relation::cases() as $relation)
            @if ($relation !== Relation::Parent)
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
