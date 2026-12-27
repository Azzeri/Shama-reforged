<?php

declare(strict_types=1);

namespace App\Genealogy\Rules;

use App\Genealogy\FamilyGraph;

/**
 * Says whether making someone a parent of a child would turn a person into their own ancestor.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class WouldBeOwnAncestor
{
    public function isSatisfiedBy(FamilyGraph $graph, int $childId, int $parentId): bool
    {
        return $childId === $parentId || $graph->isAncestor($childId, $parentId);
    }
}
