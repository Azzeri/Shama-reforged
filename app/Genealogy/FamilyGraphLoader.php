<?php

declare(strict_types=1);

namespace App\Genealogy;

use App\Models\Marriage;
use App\Models\Person;
use Illuminate\Support\Facades\DB;

/**
 * Reads the family graph from the database.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class FamilyGraphLoader
{
    private const NO_BIRTH = '9999';

    public function load(): FamilyGraph
    {
        $people = Person::query()->get(['id', 'birth', 'sex'])
            ->sortBy(fn (Person $person) => [$person->birth ?? self::NO_BIRTH, $person->id])
            ->values();

        $links = DB::table(Person::PARENT_LINKS_TABLE)
            ->orderBy('id')
            ->get([Person::CHILD_COLUMN, Person::PARENT_COLUMN])
            ->map(fn (object $row) => [
                'child' => (int) $row->{Person::CHILD_COLUMN},
                'parent' => (int) $row->{Person::PARENT_COLUMN},
            ])
            ->all();

        $edges = Marriage::query()->orderBy('id')->get()
            ->map(fn (Marriage $marriage) => new MarriageEdge(
                $marriage->id,
                $marriage->person_a_id,
                $marriage->person_b_id,
                $marriage->start_year,
                $marriage->end_year,
                $marriage->status,
            ))
            ->all();

        return new FamilyGraph(
            array_values($people->map(fn (Person $person) => $person->id)->all()),
            array_values($links),
            array_values($edges),
            array_values($people->filter(fn (Person $person) => $person->sex === Sex::Male)
                ->map(fn (Person $person) => $person->id)
                ->all()),
        );
    }
}
