<?php

declare(strict_types=1);

namespace App\Genealogy;

use App\Models\Person;
use Illuminate\Support\Collection;

/**
 * The nearest family of one person: parents, marriages, brothers and sisters, children.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class Circle
{
    /**
     * Constructor
     *
     * @param  list<Person>  $parents
     * @param  list<array{partner: Person, ordinal: ?int, start: ?int, end: ?int, children: int}>  $unions
     * @param  list<Person>  $siblings
     * @param  list<Person>  $children
     */
    private function __construct(
        public Person $person,
        public array $parents,
        public array $unions,
        public array $siblings,
        public array $children,
    ) {}

    /**
     * @param  Collection<int, Person>  $people  everybody, by id
     */
    public static function around(FamilyGraph $graph, Collection $people, Person $person): self
    {
        $pick = fn (array $ids): array => array_values(array_filter(
            array_map(fn (int $id) => $people->get($id), $ids),
        ));

        $unions = [];
        $married = [];
        foreach ($graph->marriagesOf($person->id) as $edge) {
            $partner = $people->get($edge->partnerOf($person->id));
            if ($partner !== null) {
                $married[] = $partner->id;
                $unions[] = [
                    'partner' => $partner,
                    'ordinal' => $graph->ordinalOf($edge, $person->id),
                    'start' => $edge->startYear,
                    'end' => $edge->endYear,
                    'children' => count($graph->childrenWith($person->id, $partner->id)),
                ];
            }
        }
        foreach ($pick(array_values(array_diff($graph->partnersOf($person->id), $married))) as $partner) {
            $unions[] = [
                'partner' => $partner,
                'ordinal' => null,
                'start' => null,
                'end' => null,
                'children' => count($graph->childrenWith($person->id, $partner->id)),
            ];
        }

        return new self(
            $person,
            $pick($graph->parentsOf($person->id)),
            $unions,
            $pick($graph->siblingsOf($person->id)),
            $pick($graph->childrenOf($person->id)),
        );
    }

    /**
     * Who the given person is for the one in the middle of the circle, if they are that close.
     */
    public function relationOf(int $id): ?Relation
    {
        $has = fn (array $people): bool => in_array($id, array_map(fn (Person $person) => $person->id, $people), true);

        return match (true) {
            $has($this->parents) => Relation::Parent,
            $has(array_column($this->unions, 'partner')) => Relation::Partner,
            $has($this->children) => Relation::Child,
            $has($this->siblings) => Relation::Sibling,
            default => null,
        };
    }

    /**
     * The years of a marriage in words: "1936–1951", "od 1954", "do 1960" or nothing.
     *
     * @param  array{start: ?int, end: ?int}  $union
     */
    public static function yearsOf(array $union): string
    {
        return match (true) {
            $union['start'] !== null && $union['end'] !== null => $union['start'].'–'.$union['end'],
            $union['start'] !== null => __('since :year', ['year' => $union['start']]),
            $union['end'] !== null => __('until :year', ['year' => $union['end']]),
            default => '',
        };
    }
}
