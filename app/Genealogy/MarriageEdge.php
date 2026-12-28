<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * One marriage as the family graph sees it: two people and the years it lasted.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class MarriageEdge
{
    /**
     * Constructor
     */
    public function __construct(
        public int $id,
        public int $a,
        public int $b,
        public ?int $startYear = null,
        public ?int $endYear = null,
        public MarriageStatus $status = MarriageStatus::Married,
    ) {}

    public function partnerOf(int $personId): int
    {
        return $personId === $this->a ? $this->b : $this->a;
    }
}
