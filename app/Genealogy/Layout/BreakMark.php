<?php

declare(strict_types=1);

namespace App\Genealogy\Layout;

/**
 * The two short slashes across the line of a couple who divorced.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class BreakMark
{
    /**
     * Constructor
     */
    public function __construct(public int $x, public int $y) {}
}
