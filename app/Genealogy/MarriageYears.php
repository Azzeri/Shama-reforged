<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * The wedding year and the year a marriage ended, both optional.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class MarriageYears
{
    /**
     * Constructor
     *
     * @throws RuleViolation
     */
    public function __construct(public ?int $start = null, public ?int $end = null)
    {
        if ($start !== null && $end !== null && $end < $start) {
            throw new RuleViolation(Refusal::EndBeforeStart);
        }
    }

    /**
     * @throws RuleViolation
     */
    public static function fromForm(?string $start, ?string $end): self
    {
        return new self(LifeDate::parseYear($start), LifeDate::parseYear($end));
    }
}
