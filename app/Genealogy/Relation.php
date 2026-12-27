<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * Who a person is for another one: the choice made when adding a relative
 * and the word shown next to a relative.
 *
 * @author Mariusz Waloszczyk
 */
enum Relation: string
{
    case Parent = 'parent';
    case Partner = 'partner';
    case Child = 'child';
    case Sibling = 'sibling';

    /**
     * Name of the choice in the "new person" form.
     */
    public function label(): string
    {
        return match ($this) {
            self::Parent => __('Parent'),
            self::Partner => __('Partner'),
            self::Child => __('Child'),
            self::Sibling => __('Siblings'),
        };
    }

    /**
     * The word for one relative of this kind, by their sex.
     */
    public function role(?Sex $sex): string
    {
        return match ($this) {
            self::Parent => match ($sex) {
                Sex::Male => __('Father'),
                Sex::Female => __('Mother'),
                null => __('Parent'),
            },
            self::Partner => match ($sex) {
                Sex::Male => __('Husband'),
                Sex::Female => __('Wife'),
                null => __('Partner'),
            },
            self::Child => match ($sex) {
                Sex::Male => __('Son'),
                Sex::Female => __('Daughter'),
                null => __('Child'),
            },
            self::Sibling => match ($sex) {
                Sex::Male => __('Brother'),
                Sex::Female => __('Sister'),
                null => __('Sibling'),
            },
        };
    }

    /**
     * The word for a placeholder of this kind: a relative nothing is known about yet.
     */
    public function unknownRole(?Sex $sex): string
    {
        return match ($this) {
            self::Parent => match ($sex) {
                Sex::Male => __('Unknown father'),
                Sex::Female => __('Unknown mother'),
                null => __('Unknown parent'),
            },
            default => __('Unknown person'),
        };
    }
}
