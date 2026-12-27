<?php

declare(strict_types=1);

namespace App\Genealogy\Rules;

use App\Genealogy\FamilyGraph;

/**
 * Says whether a person can still be given a parent: nobody has more than two.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class HasFreeParentSlot
{
    public const MAX_PARENTS = 2;

    public function isSatisfiedBy(FamilyGraph $graph, int $childId): bool
    {
        return count($graph->parentsOf($childId)) < self::MAX_PARENTS;
    }
}
