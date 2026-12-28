<?php

use App\Genealogy\FamilyTree;
use App\Genealogy\LifeDate;
use App\Genealogy\MarriageStatus;
use App\Genealogy\MarriageYears;
use App\Genealogy\OtherParent;
use App\Genealogy\ParentSlot;
use App\Genealogy\PersonData;
use App\Genealogy\Relation;
use App\Genealogy\RuleViolation;
use App\Genealogy\Rules\HasFreeParentSlot;
use App\Genealogy\Sex;
use App\Models\Marriage;
use App\Models\Person;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One form for a new relative of a person (who they are for that person comes first)
 * and for changing a person already in the tree.
 */
new #[Layout('layouts::app')] class extends Component {
    public const ERROR_FORM = 'form';

    private const RETURN_TO_CARD = 'karta';

    /** The person being changed; null when a new one is added. */
    #[Locked]
    public ?int $personId = null;

    /** The person the new one is added to. */
    #[Url(as: 'osoba')]
    public ?int $anchorId = null;

    #[Url(as: 'relacja')]
    public string $relation = '';

    #[Url(as: 'powrot')]
    public string $return = '';

    /** The sex a "father" or "mother" shortcut asked for. */
    #[Url(as: ParentSlot::SEX_PARAMETER)]
    public string $presetSex = '';

    public string $sex = '';

    public string $givenName = '';

    public string $surname = '';

    public string $maidenName = '';

    public string $birth = '';

    public string $death = '';

    public string $place = '';

    public string $weddingYear = '';

    public string $endYear = '';

    /** What kind of couple the new partner and the person are. */
    public string $marriageStatus = MarriageStatus::Married->value;

    public string $otherParent = '';

    public bool $isUnknown = false;

    public string $notes = '';

    /** The surname the form filled in by itself, to know whether it may still be replaced. */
    public string $suggestedSurname = '';

    /**
     * @var array<int, array{start: string, end: string, status: string}> years and kind of the
     *                                                                     person's marriages, by marriage id
     */
    public array $marriages = [];

    public function mount(?Person $person = null): void
    {
        if ($person?->exists) {
            $this->personId = $person->id;
            $this->fillFrom($person);

            return;
        }

        if ($this->anchor === null) {
            $this->redirectRoute('genealogy.index', navigate: true);

            return;
        }

        $allowed = array_column($this->relations(), 'value');
        if (! in_array($this->relation, $allowed, true)) {
            $this->relation = $allowed[0];
        }
        $this->suggest();
    }

    public function render()
    {
        return $this->view()->title($this->personId === null ? __('New person') : __('Edit person'));
    }

    #[Computed]
    public function person(): ?Person
    {
        return $this->personId === null ? null : Person::query()->find($this->personId);
    }

    #[Computed]
    public function anchor(): ?Person
    {
        return $this->anchorId === null ? null : Person::query()->find($this->anchorId);
    }

    /**
     * Partners of the person the child is added to: the possible other parents.
     *
     * @return Collection<int, Person>
     */
    #[Computed]
    public function partners(): Collection
    {
        $ids = app(FamilyTree::class)->graph()->partnersOf($this->anchorId ?? 0);

        return Person::query()->findMany($ids)
            ->sortBy(fn (Person $person) => array_search($person->id, $ids, true))
            ->values();
    }

    /**
     * How many marriages the person the partner is added to already has.
     */
    #[Computed]
    public function marriageCount(): int
    {
        return count(app(FamilyTree::class)->graph()->marriagesOf($this->anchorId ?? 0));
    }

    /**
     * Marriages of the person being changed, with the partner of each.
     *
     * @return list<array{id: int, partner: string}>
     */
    #[Computed]
    public function ownMarriages(): array
    {
        $tree = app(FamilyTree::class);
        $people = $tree->people();
        $rows = [];
        foreach ($tree->graph()->marriagesOf($this->personId ?? 0) as $edge) {
            $partner = $people->get($edge->partnerOf($this->personId));
            $rows[] = ['id' => $edge->id, 'partner' => $partner?->fullName() ?? __('Unknown person')];
        }

        return $rows;
    }

    /**
     * Who the new person can be for the anchor; a parent only while a parent's place is free.
     *
     * @return list<Relation>
     */
    public function relations(): array
    {
        $graph = app(FamilyTree::class)->graph();

        return array_values(array_filter(
            Relation::cases(),
            fn (Relation $relation) => $relation !== Relation::Parent
                || app(HasFreeParentSlot::class)->isSatisfiedBy($graph, $this->anchorId ?? 0),
        ));
    }

    public function updatedRelation(): void
    {
        $this->resetErrorBag();
        $this->suggest();
    }

    public function save(): void
    {
        $this->resetErrorBag();
        $tree = app(FamilyTree::class);

        try {
            $data = PersonData::fromForm($this->only([
                'sex', 'givenName', 'surname', 'maidenName', 'birth', 'death', 'place', 'notes', 'isUnknown',
            ]));

            if ($this->person !== null) {
                $years = array_map(
                    fn (array $row) => MarriageYears::fromForm($row['start'], $row['end']),
                    $this->marriages,
                );
                $tree->update($this->person, $data);
                foreach (Marriage::query()->findMany(array_column($this->ownMarriages, 'id')) as $marriage) {
                    $tree->changeYears($marriage, $years[$marriage->id] ?? new MarriageYears);
                    $tree->changeStatus(
                        $marriage,
                        MarriageStatus::tryFrom($this->marriages[$marriage->id]['status'] ?? '') ?? $marriage->status,
                    );
                }
            } else {
                $tree->add(
                    $this->anchor,
                    Relation::from($this->relation),
                    $data,
                    MarriageYears::fromForm($this->weddingYear, $this->endYear),
                    OtherParent::fromForm($this->otherParent),
                    MarriageStatus::tryFrom($this->marriageStatus) ?? MarriageStatus::Married,
                );
            }
        } catch (RuleViolation $e) {
            $this->addError(self::ERROR_FORM, $e->getMessage());

            return;
        }

        $this->leave($this->personId ?? $this->anchorId);
    }

    public function delete(): void
    {
        try {
            app(FamilyTree::class)->delete($this->person);
        } catch (RuleViolation $e) {
            $this->addError(self::ERROR_FORM, $e->getMessage());

            return;
        }

        $this->redirectRoute('genealogy.index', navigate: true);
    }

    /**
     * Where the form came from: the person's own screen (phone) or the tree.
     */
    public function backUrl(): string
    {
        $id = $this->personId ?? $this->anchorId;
        $person = $this->person ?? $this->anchor;

        return $this->return === self::RETURN_TO_CARD && ! $person?->is_unknown
            ? route('genealogy.person', $id)
            : route('genealogy.index', ['osoba' => $person?->is_unknown ? null : $id]);
    }

    private function leave(?int $id): void
    {
        $this->redirect(
            $this->return === self::RETURN_TO_CARD
                ? route('genealogy.person', $id)
                : route('genealogy.index', ['osoba' => $id]),
            navigate: true,
        );
    }

    private function fillFrom(Person $person): void
    {
        $this->sex = $person->sex->value ?? '';
        $this->givenName = (string) $person->given_name;
        $this->surname = (string) $person->surname;
        $this->maidenName = (string) $person->maiden_name;
        $this->birth = $person->birth === null ? '' : LifeDate::display($person->birth);
        $this->death = $person->death === null ? '' : LifeDate::display($person->death);
        $this->place = (string) $person->place;
        $this->notes = (string) $person->notes;
        $this->isUnknown = false;
        if ($person->is_unknown) {
            $this->suggestForPlaceholder($person);
        }

        foreach (app(FamilyTree::class)->graph()->marriagesOf($person->id) as $edge) {
            $this->marriages[$edge->id] = [
                'start' => (string) $edge->startYear,
                'end' => (string) $edge->endYear,
                'status' => $edge->status->value,
            ];
        }
    }

    /**
     * A placeholder being filled in starts with the sex the shortcut asked for
     * and the family surname of the child it is a parent of.
     */
    private function suggestForPlaceholder(Person $placeholder): void
    {
        $this->sex = Sex::tryFrom($this->presetSex)?->value ?? $this->sex;

        $childId = app(FamilyTree::class)->graph()->childrenOf($placeholder->id)[0] ?? null;
        $child = $childId === null ? null : Person::query()->find($childId);
        if ($this->surname === '') {
            $this->surname = (string) ($child?->maiden_name ?? $child?->surname);
        }
    }

    /**
     * Fills in what can be guessed from the relation: the family surname and the likely sex.
     */
    private function suggest(): void
    {
        $anchor = $this->anchor;
        $relation = Relation::from($this->relation);
        $partners = $this->partners;
        $father = $anchor->sex === Sex::Male ? $anchor : $partners->first(fn (Person $p) => $p->sex === Sex::Male);

        $surname = match ($relation) {
            Relation::Parent, Relation::Sibling => $anchor->maiden_name ?? $anchor->surname,
            Relation::Child => $father?->surname ?? $anchor->surname,
            Relation::Partner => $anchor->sex === Sex::Male ? $anchor->surname : null,
        };
        if ($this->surname === $this->suggestedSurname) {
            $this->surname = (string) $surname;
        }
        $this->suggestedSurname = (string) $surname;

        $this->sex = match ($relation) {
            Relation::Partner => $anchor->sex?->other()->value ?? '',
            Relation::Parent => Sex::tryFrom($this->presetSex)?->value ?? '',
            default => '',
        };
        $this->otherParent = $relation === Relation::Child && $partners->count() === 1
            ? (string) $partners->first()->id
            : '';
    }
}; ?>

@php
    $person = $this->person;
    $anchor = $this->anchor;
    $subject = $person ?? $anchor;
    $adding = $person === null;
    $relationCase = $adding ? Relation::tryFrom($relation) : null;
@endphp

<section class="w-full space-y-4 pb-24 lg:max-w-[520px] lg:pb-0">
    @if ($subject !== null)
    <div class="space-y-1">
        <x-ui.back-button :href="$this->backUrl()" :label="$subject->is_unknown ? __('Tree') : $subject->fullName()" />
        <h1 data-large-title class="font-fraunces text-[28px] lg:text-[32px] font-semibold leading-tight tracking-[-0.01em] text-ink">{{ $adding ? __('New person') : ($person->is_unknown ? __('Fill in the person') : __('Edit person')) }}</h1>
        @if ($adding)
        <p class="text-[15px] text-muted">{{ __('Who is this person for: :name?', ['name' => $anchor->fullName()]) }}</p>
        @endif
    </div>

    <form wire:submit="save" class="space-y-4">
        @if ($adding)
        <x-ui.segmented model="relation" :value="$relation" :options="collect($this->relations())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
        @endif

        <x-genealogy.fields :sex="$sex" :focus="$adding || $person->is_unknown" />

        @if ($relationCase === Relation::Partner)
        @php $chosenStatus = MarriageStatus::tryFrom($marriageStatus) ?? MarriageStatus::Married; @endphp
        <div>
            <x-ui.eyebrow>{{ __('Kind of couple') }}</x-ui.eyebrow>
            <x-ui.segmented model="marriageStatus" :value="$marriageStatus" size="sm" :options="collect(MarriageStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
        </div>
        <div class="grid grid-cols-2 gap-3">
            <label class="block min-w-0">
                <x-ui.eyebrow>{{ $chosenStatus === MarriageStatus::Partners ? __('Together since') : __('Wedding') }}</x-ui.eyebrow>
                <x-ui.text-input wire:model="weddingYear" inputmode="numeric" placeholder="{{ __('year') }}" class="w-full" />
            </label>
            @if ($chosenStatus->hasEnded() || $endYear !== '')
            <label class="block min-w-0">
                <x-ui.eyebrow>{{ $chosenStatus === MarriageStatus::Divorced ? __('Divorce') : __('End of the marriage') }}</x-ui.eyebrow>
                <x-ui.text-input wire:model="endYear" inputmode="numeric" placeholder="{{ __('year, if known') }}" class="w-full" />
            </label>
            @endif
        </div>
        @if ($this->marriageCount > 0)
        <p class="text-[13px] text-muted">{{ __('This will be marriage no. :number of this person — the earlier ones stay in the tree.', ['number' => $this->marriageCount + 1]) }}</p>
        @endif
        @endif

        @if ($relationCase === Relation::Child && $this->partners->isNotEmpty())
        <div>
            <x-ui.eyebrow>{{ __('The other parent') }}</x-ui.eyebrow>
            <div class="flex flex-wrap gap-2">
                @foreach ($this->partners as $partner)
                <x-ui.chip wire:key="other-{{ $partner->id }}" wire:click="$set('otherParent', '{{ $partner->id }}')" :active="$otherParent === (string) $partner->id">{{ $partner->fullName() }}</x-ui.chip>
                @endforeach
                <x-ui.chip wire:click="$set('otherParent', '{{ OtherParent::NONE }}')" :active="$otherParent === OtherParent::NONE">{{ __('Somebody else / unknown') }}</x-ui.chip>
            </div>
        </div>
        @endif

        @if ($relationCase === Relation::Sibling && app(FamilyTree::class)->graph()->parentsOf($anchor->id) === [])
        <p class="text-[13px] text-muted">{{ __('Siblings are joined by their parents: an unknown parent will appear in the tree, to be filled in later.') }}</p>
        @endif

        @foreach ($this->ownMarriages as $marriage)
        @php $rowStatus = MarriageStatus::tryFrom($marriages[$marriage['id']]['status'] ?? '') ?? MarriageStatus::Married; @endphp
        <div wire:key="marriage-{{ $marriage['id'] }}" class="space-y-2">
            <x-ui.eyebrow class="mb-0!">{{ __('Couple with: :name', ['name' => $marriage['partner']]) }}</x-ui.eyebrow>
            <x-ui.segmented model="marriages.{{ $marriage['id'] }}.status" :value="$rowStatus->value" size="sm" :options="collect(MarriageStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all()" />
            <div class="grid grid-cols-2 gap-3">
                <x-ui.text-input wire:model="marriages.{{ $marriage['id'] }}.start" inputmode="numeric" placeholder="{{ $rowStatus === MarriageStatus::Partners ? __('since (year)') : __('wedding year') }}" aria-label="{{ __('Wedding') }}" class="w-full min-w-0" />
                @if ($rowStatus->hasEnded() || ($marriages[$marriage['id']]['end'] ?? '') !== '')
                <x-ui.text-input wire:model="marriages.{{ $marriage['id'] }}.end" inputmode="numeric" placeholder="{{ $rowStatus === MarriageStatus::Divorced ? __('divorce year') : __('year, if it ended') }}" aria-label="{{ __('End of the marriage') }}" class="w-full min-w-0" />
                @endif
            </div>
        </div>
        @endforeach

        @if ($adding)
        <x-ui.toggle wire:model="isUnknown" :label="__('Unknown person')" :hint="__('An empty place stays, to be filled in later')" />
        @endif

        <label class="block">
            <x-ui.eyebrow>{{ __('Notes') }}</x-ui.eyebrow>
            <x-ui.textarea wire:model="notes" rows="3" placeholder="{{ __('Optional — everything worth remembering') }}" class="min-h-[84px]" />
        </label>

        <x-ui.field-error :name="$this::ERROR_FORM" />

        @if (! $adding && ! $person->is_me)
        <div x-data="{ confirming: false }">
            <button type="button" x-show="! confirming" x-on:click="confirming = true" class="h-11 text-[15px] font-semibold text-terracotta">{{ $person->is_unknown ? __('Remove this empty place') : __('Delete person') }}</button>
            <div x-show="confirming" style="display: none" class="flex items-center gap-2 rounded-[14px] bg-today px-3.5 py-2.5">
                <span class="min-w-0 flex-1 text-[14px] font-medium text-today-ink">{{ __('Delete “:name”?', ['name' => $person->fullName()]) }}</span>
                <button type="button" x-on:click="confirming = false" class="h-10 rounded-full border border-field bg-surface px-4 text-[14px] font-semibold text-ink">{{ __('No') }}</button>
                <button type="button" wire:click="delete" class="h-10 rounded-full bg-terracotta px-4 text-[14px] font-semibold text-white">{{ __('Delete') }}</button>
            </div>
        </div>
        @endif

        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-cream/95 px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] backdrop-blur lg:static lg:border-0 lg:bg-transparent lg:p-0 lg:backdrop-blur-none">
            <div class="mx-auto flex max-w-xl items-center gap-3 lg:mx-0 lg:max-w-none">
                <a href="{{ $this->backUrl() }}" x-data x-on:click.prevent="window.goBack($el.href)" class="flex h-12 flex-1 items-center justify-center rounded-[14px] border border-field bg-surface px-4 text-[15px] font-semibold text-ink">{{ __('Cancel') }}</a>
                <button type="submit" wire:loading.attr="disabled" wire:target="save" class="flex h-12 flex-[2] items-center justify-center rounded-[14px] bg-terracotta px-5 text-[15px] font-semibold text-white hover:bg-terracotta-dark disabled:opacity-45">{{ $adding ? __('Add person') : __('Save') }}</button>
            </div>
        </div>
    </form>
    @endif
</section>
