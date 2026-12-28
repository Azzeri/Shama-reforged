<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * What kind of couple two people are: married, divorced, or partners who never married.
 * Widowhood is not written down: it follows from the dates of death.
 *
 * @author Mariusz Waloszczyk
 */
enum MarriageStatus: string
{
    case Married = 'married';
    case Divorced = 'divorced';
    case Partners = 'partners';

    /**
     * Name of the choice next to a couple.
     */
    public function label(): string
    {
        return match ($this) {
            self::Married => __('Marriage'),
            self::Divorced => __('Divorce'),
            self::Partners => __('Partnership'),
        };
    }

    /**
     * The word for one of the two, by their sex: "wife", "ex-husband", "partner".
     */
    public function role(?Sex $sex): string
    {
        return match ($this) {
            self::Married => Relation::Partner->role($sex),
            self::Divorced => match ($sex) {
                Sex::Male => __('Ex-husband'),
                Sex::Female => __('Ex-wife'),
                null => __('Ex-spouse'),
            },
            self::Partners => match ($sex) {
                Sex::Male => __('Partner (he)'),
                Sex::Female => __('Partner (she)'),
                null => __('Partner'),
            },
        };
    }

    /**
     * The years of the couple in words: "od 1998", "1936–1951", "rozwód 2010" or nothing.
     */
    public function years(?int $start, ?int $end): string
    {
        return match (true) {
            $start !== null && $end !== null => $start.'–'.$end,
            $start !== null && $this === self::Divorced => __('wedding :year', ['year' => $start]),
            $start !== null => __('since :year', ['year' => $start]),
            $end !== null && $this === self::Divorced => __('divorce :year', ['year' => $end]),
            $end !== null => __('until :year', ['year' => $end]),
            default => '',
        };
    }

    /**
     * Whether the year the couple ended is asked for right away.
     */
    public function hasEnded(): bool
    {
        return $this === self::Divorced;
    }
}
