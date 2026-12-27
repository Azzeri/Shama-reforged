<?php

declare(strict_types=1);

namespace App\Genealogy;

use DomainException;

/**
 * A change the family tree refused; the message is ready to show.
 *
 * @author Mariusz Waloszczyk
 */
final class RuleViolation extends DomainException
{
    /**
     * Constructor
     */
    public function __construct(public readonly Refusal $refusal)
    {
        parent::__construct($refusal->message());
    }
}
