<?php

declare(strict_types=1);

namespace App\Genealogy;

use App\Genealogy\Rules\ConnectsOthers;
use App\Genealogy\Rules\HasFreeParentSlot;
use App\Genealogy\Rules\WouldBeOwnAncestor;
use App\Models\Marriage;
use App\Models\Person;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every change of the family tree goes through here, so the rules hold: one
 * centre, at most two parents, nobody their own ancestor, nobody married to themselves.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class FamilyTree
{
    /**
     * Constructor
     */
    public function __construct(
        private FamilyGraphLoader $loader,
        private WouldBeOwnAncestor $wouldBeOwnAncestor,
        private HasFreeParentSlot $hasFreeParentSlot,
        private ConnectsOthers $connectsOthers,
    ) {}

    public function graph(): FamilyGraph
    {
        return $this->loader->load();
    }

    /**
     * Everybody in the tree, by id.
     *
     * @return Collection<int, Person>
     */
    public function people(): Collection
    {
        return Person::query()->get()->keyBy('id');
    }

    public function me(): ?Person
    {
        return Person::query()->where('is_me', true)->first();
    }

    /**
     * Starts the tree with the person in its centre.
     *
     * @throws RuleViolation
     */
    public function createMe(PersonData $data): Person
    {
        if ($this->me() !== null) {
            throw new RuleViolation(Refusal::MeExists);
        }
        if ($data->isUnknown) {
            throw new RuleViolation(Refusal::NameRequired);
        }

        return Person::query()->create([...$data->attributes(), 'is_me' => true]);
    }

    /**
     * Adds a new person as a relative of an existing one.
     *
     * @throws RuleViolation
     */
    public function add(
        Person $anchor,
        Relation $relation,
        PersonData $data,
        ?MarriageYears $years = null,
        ?OtherParent $otherParent = null,
        MarriageStatus $status = MarriageStatus::Married,
    ): Person {
        return DB::transaction(fn () => match ($relation) {
            Relation::Parent => $this->addParent($anchor, $data),
            Relation::Partner => $this->addPartner($anchor, $data, $years ?? new MarriageYears, $status),
            Relation::Child => $this->addChild($anchor, $data, $otherParent ?? OtherParent::undecided()),
            Relation::Sibling => $this->addSibling($anchor, $data),
        });
    }

    /**
     * @throws RuleViolation
     */
    public function update(Person $person, PersonData $data): void
    {
        if ($person->is_me && $data->isUnknown) {
            throw new RuleViolation(Refusal::NameRequired);
        }

        $person->update($data->attributes());
    }

    public function saveNotes(Person $person, ?string $notes): void
    {
        $person->update(['notes' => trim((string) $notes) ?: null]);
    }

    /**
     * Makes one existing person a parent of another.
     *
     * @throws RuleViolation
     */
    public function linkParent(Person $child, Person $parent): void
    {
        $graph = $this->graph();

        if ($this->wouldBeOwnAncestor->isSatisfiedBy($graph, $child->id, $parent->id)) {
            throw new RuleViolation(Refusal::OwnAncestor);
        }
        if (in_array($parent->id, $graph->parentsOf($child->id), true)) {
            throw new RuleViolation(Refusal::AlreadyParent);
        }
        if (! $this->hasFreeParentSlot->isSatisfiedBy($graph, $child->id)) {
            throw new RuleViolation(Refusal::ParentsFull);
        }

        DB::table(Person::PARENT_LINKS_TABLE)->insert([
            Person::CHILD_COLUMN => $child->id,
            Person::PARENT_COLUMN => $parent->id,
        ]);
    }

    /**
     * @throws RuleViolation
     */
    public function marry(
        Person $a,
        Person $b,
        MarriageYears $years,
        MarriageStatus $status = MarriageStatus::Married,
    ): Marriage {
        if ($a->id === $b->id) {
            throw new RuleViolation(Refusal::SelfMarriage);
        }

        return Marriage::query()->create([
            Marriage::PERSON_A_COLUMN => $a->id,
            Marriage::PERSON_B_COLUMN => $b->id,
            'start_year' => $years->start,
            'end_year' => $years->end,
            'status' => $status,
        ]);
    }

    public function changeYears(Marriage $marriage, MarriageYears $years): void
    {
        $marriage->update(['start_year' => $years->start, 'end_year' => $years->end]);
    }

    /**
     * Says what kind of couple the two are; the years stay as they were.
     */
    public function changeStatus(Marriage $marriage, MarriageStatus $status): void
    {
        $marriage->update(['status' => $status]);
    }

    /**
     * Whether some relatives of the person would lose their connection without them.
     */
    public function connectsOthers(Person $person): bool
    {
        return $this->connectsOthers->isSatisfiedBy($this->graph(), $person->id);
    }

    /**
     * Deletes a person with their links and marriages; everybody else stays.
     * Placeholders left with nobody around them go too.
     *
     * @throws RuleViolation
     */
    public function delete(Person $person): void
    {
        if ($person->is_me) {
            throw new RuleViolation(Refusal::MeCannotBeDeleted);
        }

        DB::transaction(function () use ($person) {
            $this->remove([$person->id]);

            $graph = $this->graph();
            $lonely = Person::query()->where('is_unknown', true)->pluck('id')
                ->filter(fn (int $id) => $graph->neighboursOf($id) === [])
                ->all();
            $this->remove(array_values($lonely));
        });
    }

    /**
     * The two parents of a person are a couple from then on; the years of their
     * marriage can be written down later.
     *
     * @throws RuleViolation
     */
    private function addParent(Person $child, PersonData $data): Person
    {
        if (! $this->hasFreeParentSlot->isSatisfiedBy($this->graph(), $child->id)) {
            throw new RuleViolation(Refusal::ParentsFull);
        }

        $parent = Person::query()->create($data->attributes());
        $this->linkParent($child, $parent);

        foreach (array_diff($this->graph()->parentsOf($child->id), [$parent->id]) as $otherId) {
            $this->marry(Person::query()->findOrFail($otherId), $parent, new MarriageYears);
        }

        return $parent;
    }

    /**
     * @throws RuleViolation
     */
    private function addPartner(
        Person $anchor,
        PersonData $data,
        MarriageYears $years,
        MarriageStatus $status,
    ): Person {
        $partner = Person::query()->create($data->attributes());
        $this->marry($anchor, $partner, $years, $status);

        return $partner;
    }

    /**
     * With one partner the child is theirs too; with several the choice has to be made.
     *
     * @throws RuleViolation
     */
    private function addChild(Person $parent, PersonData $data, OtherParent $otherParent): Person
    {
        $partners = $this->graph()->partnersOf($parent->id);

        if (! $otherParent->decided) {
            if (count($partners) > 1) {
                throw new RuleViolation(Refusal::ChooseOtherParent);
            }
            $otherParent = $partners === [] ? OtherParent::none() : OtherParent::partner($partners[0]);
        }
        if ($otherParent->partnerId !== null && ! in_array($otherParent->partnerId, $partners, true)) {
            throw new RuleViolation(Refusal::NotAPartner);
        }

        $child = Person::query()->create($data->attributes());
        $this->linkParent($child, $parent);
        if ($otherParent->partnerId !== null) {
            $this->linkParent($child, Person::query()->findOrFail($otherParent->partnerId));
        }

        return $child;
    }

    /**
     * Siblings share parents, so a person without any first gets an unknown one.
     *
     * @throws RuleViolation
     */
    private function addSibling(Person $anchor, PersonData $data): Person
    {
        $parentIds = $this->graph()->parentsOf($anchor->id);

        if ($parentIds === []) {
            $placeholder = Person::query()->create(PersonData::unknown()->attributes());
            $this->linkParent($anchor, $placeholder);
            $parentIds = [$placeholder->id];
        }

        $sibling = Person::query()->create($data->attributes());
        foreach (Person::query()->findMany($parentIds) as $parent) {
            $this->linkParent($sibling, $parent);
        }

        return $sibling;
    }

    /**
     * @param  list<int>  $ids
     */
    private function remove(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        DB::table(Person::PARENT_LINKS_TABLE)
            ->whereIn(Person::CHILD_COLUMN, $ids)
            ->orWhereIn(Person::PARENT_COLUMN, $ids)
            ->delete();
        Marriage::query()
            ->whereIn(Marriage::PERSON_A_COLUMN, $ids)
            ->orWhereIn(Marriage::PERSON_B_COLUMN, $ids)
            ->delete();
        Person::query()->whereIn('id', $ids)->delete();
    }
}
