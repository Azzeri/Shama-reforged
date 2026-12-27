<?php

declare(strict_types=1);

namespace App\Quests;

/**
 * Names of the fields of a quest row and of a progress entry, as the old app
 * wrote them to its JSON files (the export and import still use that format).
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Field
{
    public const KEY = 'key';

    public const PAGE = 'page';

    public const NAME = 'name';

    public const URL = 'url';

    public const SECTION = 'section';

    public const GROUP = 'group';

    public const HEADER = 'header';

    public const DESCRIPTION = 'description';

    public const GIVER = 'giver';

    public const PLACE = 'place';

    public const REV = 'rev';

    public const FIRST_SEEN = 'first_seen';

    public const STATE = 'state';

    public const AT = 'at';

    public const QUESTS = 'quests';

    public const UPDATED_AT = 'updated_at';

    public const LIST_REV = 'list_rev';

    public const LAST_UPDATE = 'last_update';

    /** Quest fields copied into a progress entry, so a quest that leaves the list can still be shown. */
    public const SNAPSHOT = [
        self::PAGE, self::NAME, self::URL, self::SECTION, self::GROUP, self::HEADER, self::DESCRIPTION,
    ];

    /**
     * @param  array<string, mixed>  $quest
     * @return array<string, string>
     */
    public static function snapshot(array $quest): array
    {
        $copy = [];

        foreach (self::SNAPSHOT as $field) {
            $copy[$field] = self::text($quest[$field] ?? null);
        }

        return $copy;
    }

    /** A value as text; anything that is not a plain value becomes an empty string. */
    public static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
