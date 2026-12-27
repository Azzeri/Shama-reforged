<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * The answer to "who is the other parent of the new child": a partner of the
 * person, nobody known, or no answer yet.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class OtherParent
{
    public const NONE = 'none';

    private function __construct(public bool $decided, public ?int $partnerId) {}

    public static function undecided(): self
    {
        return new self(false, null);
    }

    public static function none(): self
    {
        return new self(true, null);
    }

    public static function partner(int $partnerId): self
    {
        return new self(true, $partnerId);
    }

    /**
     * Reads the choice of the form: empty, "none" or the partner's id.
     */
    public static function fromForm(?string $value): self
    {
        return match (true) {
            $value === null || $value === '' => self::undecided(),
            $value === self::NONE => self::none(),
            default => self::partner((int) $value),
        };
    }
}
