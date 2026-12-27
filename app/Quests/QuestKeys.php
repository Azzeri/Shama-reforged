<?php

declare(strict_types=1);

namespace App\Quests;

/**
 * Gives every quest row its key. The key is the wiki page; a page listed more
 * than once gets its place on the list appended.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class QuestKeys
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function assign(array $rows): array
    {
        $counts = array_count_values(array_map(fn (array $row) => (string) $row[Field::PAGE], $rows));
        $used = [];

        foreach ($rows as $index => $row) {
            $key = (string) $row[Field::PAGE];

            if ($counts[$key] > 1) {
                $key = sprintf(
                    '%s@%s/%s/%s',
                    $row[Field::PAGE],
                    $row[Field::SECTION],
                    $row[Field::GROUP],
                    $row[Field::HEADER],
                );
            }

            $base = $key;
            $number = 2;

            while (isset($used[$key])) {
                $key = $base.'#'.$number;
                $number++;
            }

            $used[$key] = true;
            $rows[$index][Field::KEY] = $key;
        }

        return $rows;
    }

    /** Wiki page a key was made from. */
    public static function page(string $key): string
    {
        return explode('@', $key)[0];
    }
}
