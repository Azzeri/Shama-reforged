<?php

declare(strict_types=1);

namespace App\Genealogy\Rules;

use App\Genealogy\FamilyGraph;

/**
 * Says whether a person holds parts of the tree together: without them some
 * of their relatives would no longer be connected to each other.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class ConnectsOthers
{
    public function isSatisfiedBy(FamilyGraph $graph, int $personId): bool
    {
        $neighbours = $graph->neighboursOf($personId);
        if (count($neighbours) < 2) {
            return false;
        }

        $reached = $graph->reachableFrom($neighbours[0], [$personId]);

        return array_diff($neighbours, $reached) !== [];
    }
}
