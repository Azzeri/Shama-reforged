<?php

declare(strict_types=1);

namespace App\Genealogy\Layout;

/**
 * The numbered circle on a couple's line: which marriage in a row it is.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Knot
{
    /**
     * Constructor
     */
    public function __construct(public int $x, public int $y, public int $number) {}
}
