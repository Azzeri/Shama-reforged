<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * Children who have exactly the same parents, with those parents (one or two).
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Family
{
    /**
     * Constructor
     *
     * @param  list<int>  $parents
     * @param  list<int>  $children
     */
    public function __construct(public array $parents, public array $children) {}
}
