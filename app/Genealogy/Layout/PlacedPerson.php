<?php

declare(strict_types=1);

namespace App\Genealogy\Layout;

/**
 * Where a person's box stands in the drawing (its top left corner) and in which generation row.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class PlacedPerson
{
    /**
     * Constructor
     */
    public function __construct(public int $id, public int $x, public int $y, public int $row) {}
}
