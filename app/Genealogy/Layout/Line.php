<?php

declare(strict_types=1);

namespace App\Genealogy\Layout;

/**
 * A straight piece of a connection between boxes; always horizontal or vertical.
 * The line of a couple is drawn in the style of what the two are for each other.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Line
{
    /**
     * Constructor
     */
    public function __construct(
        public int $x1,
        public int $y1,
        public int $x2,
        public int $y2,
        public LineStyle $style = LineStyle::Solid,
    ) {}
}
