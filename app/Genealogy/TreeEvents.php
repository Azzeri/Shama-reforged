<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * Names of the messages the genealogy screens send to each other.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class TreeEvents
{
    /** A person was chosen somewhere outside the tree (the side panel). */
    public const SELECT = 'genealogy-select';

    /** People or their links changed: the tree has to be read again. */
    public const CHANGED = 'genealogy-changed';

    /** The drawing should move so the given person is in the middle. */
    public const CENTRE = 'genealogy-centre';
}
