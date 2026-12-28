<?php

declare(strict_types=1);

namespace App\Genealogy;

use App\Genealogy\Rules\HasFreeParentSlot;
use App\Models\Person;
use Illuminate\Support\Collection;

/**
 * The places for a father and a mother a person still has free. A parent whose
 * sex is known takes their place; an unknown placeholder keeps its place free
 * to be filled in; with two known parents nothing is free.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class ParentSlots
{
    /**
     * Constructor
     */
    private function __construct(public ?ParentSlot $father, public ?ParentSlot $mother) {}

    /**
     * @param  Collection<int, Person>  $people  everybody, by id
     */
    public static function of(FamilyGraph $graph, Collection $people, int $childId): self
    {
        $parents = array_values(array_filter(
            array_map(fn (int $id) => $people->get($id), $graph->parentsOf($childId)),
        ));
        $known = array_values(array_filter($parents, fn (Person $parent) => ! $parent->is_unknown));
        $placeholders = array_values(array_filter($parents, fn (Person $parent) => $parent->is_unknown));

        if (count($known) >= HasFreeParentSlot::MAX_PARENTS) {
            return new self(null, null);
        }

        $slot = function (Sex $sex) use ($childId, $parents, $known, $placeholders): ?ParentSlot {
            if (array_filter($known, fn (Person $parent) => $parent->sex === $sex) !== []) {
                return null;
            }

            $own = array_values(array_filter($placeholders, fn (Person $parent) => $parent->sex === $sex));
            $blank = array_values(array_filter($placeholders, fn (Person $parent) => $parent->sex === null));
            $placeholder = $own[0] ?? ($sex === Sex::Male ? ($blank[0] ?? null) : (end($blank) ?: null));

            return match (true) {
                $placeholder !== null => new ParentSlot($childId, $sex, $placeholder->id),
                count($parents) < HasFreeParentSlot::MAX_PARENTS => new ParentSlot($childId, $sex),
                default => null,
            };
        };

        return new self($slot(Sex::Male), $slot(Sex::Female));
    }

    /**
     * The free places, the father's first.
     *
     * @return list<ParentSlot>
     */
    public function free(): array
    {
        return array_values(array_filter([$this->father, $this->mother]));
    }

    /**
     * The free places the given placeholder would fill.
     *
     * @return list<ParentSlot>
     */
    public function filledBy(int $placeholderId): array
    {
        return array_values(array_filter(
            $this->free(),
            fn (ParentSlot $slot) => $slot->placeholderId === $placeholderId,
        ));
    }

    /**
     * Whether the placeholder waits in one of the free places.
     */
    public function holds(int $placeholderId): bool
    {
        return $this->filledBy($placeholderId) !== [];
    }
}
