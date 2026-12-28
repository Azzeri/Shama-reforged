<?php

declare(strict_types=1);

namespace App\Genealogy\Layout;

/**
 * The laid out tree: boxes, connecting lines, marriage numbers and divorce marks,
 * in pixels from the top left corner.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class TreeDrawing
{
    /**
     * Constructor
     *
     * @param  array<int, PlacedPerson>  $people  by person id
     * @param  list<Line>  $lines
     * @param  list<Knot>  $knots
     * @param  list<BreakMark>  $breaks
     */
    public function __construct(
        public array $people = [],
        public array $lines = [],
        public array $knots = [],
        public int $width = 0,
        public int $height = 0,
        public int $generations = 0,
        public array $breaks = [],
    ) {}
}
