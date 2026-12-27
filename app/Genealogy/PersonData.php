<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * What is written down about a person, already checked and tidied.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class PersonData
{
    /**
     * Constructor
     */
    public function __construct(
        public ?string $givenName = null,
        public ?string $surname = null,
        public ?string $maidenName = null,
        public ?Sex $sex = null,
        public ?string $birth = null,
        public ?string $death = null,
        public ?string $place = null,
        public ?string $notes = null,
        public bool $isUnknown = false,
    ) {}

    /**
     * Reads the fields of the person form. An unknown person needs no name.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws RuleViolation
     */
    public static function fromForm(array $input): self
    {
        $text = fn (string $key): ?string => trim((string) ($input[$key] ?? '')) ?: null;
        $isUnknown = (bool) ($input['isUnknown'] ?? false);
        $birth = LifeDate::parse($text('birth'));
        $death = LifeDate::parse($text('death'));

        if (! $isUnknown && $text('givenName') === null && $text('surname') === null) {
            throw new RuleViolation(Refusal::NameRequired);
        }
        if ($birth !== null && $death !== null && LifeDate::year($death) < LifeDate::year($birth)) {
            throw new RuleViolation(Refusal::EndBeforeStart);
        }

        return new self(
            $text('givenName'),
            $text('surname'),
            $text('maidenName'),
            Sex::tryFrom((string) ($input['sex'] ?? '')),
            $birth,
            $death,
            $text('place'),
            $text('notes'),
            $isUnknown,
        );
    }

    /**
     * A placeholder for a person nothing is known about yet.
     */
    public static function unknown(?Sex $sex = null): self
    {
        return new self(sex: $sex, isUnknown: true);
    }

    /**
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'given_name' => $this->givenName,
            'surname' => $this->surname,
            'maiden_name' => $this->maidenName,
            'sex' => $this->sex,
            'birth' => $this->birth,
            'death' => $this->death,
            'place' => $this->place,
            'notes' => $this->notes,
            'is_unknown' => $this->isUnknown,
        ];
    }
}
