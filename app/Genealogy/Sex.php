<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * Sex of a person; it only picks the words used for them (father or mother, son or daughter).
 *
 * @author Mariusz Waloszczyk
 */
enum Sex: string
{
    case Male = 'm';
    case Female = 'f';

    public function label(): string
    {
        return match ($this) {
            self::Male => __('Man'),
            self::Female => __('Woman'),
        };
    }

    public function other(): self
    {
        return $this === self::Male ? self::Female : self::Male;
    }
}
