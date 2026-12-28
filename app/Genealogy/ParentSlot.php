<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * A free place for the father or the mother of a person: either nobody is there
 * yet, or an unknown placeholder waits to be filled in.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class ParentSlot
{
    /** Name of the address parameter carrying the sex the form starts with. */
    public const SEX_PARAMETER = 'plec';

    /**
     * Constructor
     */
    public function __construct(public int $childId, public Sex $sex, public ?int $placeholderId = null) {}

    /**
     * "Father" or "Mother".
     */
    public function label(): string
    {
        return Relation::Parent->role($this->sex);
    }

    /**
     * Address of the form that fills the place: the placeholder's own form, or
     * the "new person" form set to a parent, both with the sex chosen already.
     *
     * @param  string|null  $return  where the form goes back to, if not to the tree
     */
    public function url(?string $return = null): string
    {
        $query = array_filter([self::SEX_PARAMETER => $this->sex->value, 'powrot' => $return]);

        return $this->placeholderId !== null
            ? route('genealogy.edit', ['person' => $this->placeholderId, ...$query])
            : route('genealogy.create', [
                'osoba' => $this->childId,
                'relacja' => Relation::Parent->value,
                ...$query,
            ]);
    }
}
