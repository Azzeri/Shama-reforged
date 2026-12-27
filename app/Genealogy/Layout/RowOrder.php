<?php

declare(strict_types=1);

namespace App\Genealogy\Layout;

use App\Genealogy\FamilyGraph;

/**
 * Sorts the people into generation rows and decides who stands next to whom.
 * Partners always stay together; their groups are moved towards their parents
 * and children in the neighbouring rows so the connecting lines cross rarely.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class RowOrder
{
    private const ROUNDS = 3;

    /**
     * @return list<list<int>> rows from the oldest generation down, each from left to right
     */
    public function rows(FamilyGraph $graph, ?int $rootId): array
    {
        [$generation, $component] = $this->generations($graph, $rootId);
        $groups = $this->partnerGroups($graph, $generation, $component);
        $groupOf = [];
        foreach ($groups as $index => $members) {
            $groupOf += array_fill_keys($members, $index);
        }

        $rows = $this->firstOrder($graph, $groups, $groupOf, $generation, $rootId);

        for ($round = 0; $round < self::ROUNDS; $round++) {
            for ($row = 1; $row < count($rows); $row++) {
                $rows[$row] = $this->sortRow($graph, $rows[$row], $rows[$row - 1], $groups, $component, true);
            }
            for ($row = count($rows) - 2; $row >= 0 && $round < self::ROUNDS - 1; $row--) {
                $rows[$row] = $this->sortRow($graph, $rows[$row], $rows[$row + 1], $groups, $component, false);
            }
        }

        return array_map(
            fn (array $row) => array_merge(...array_map(fn (int $group) => $groups[$group], $row)),
            $rows,
        );
    }

    /**
     * Generation of everybody (0 = the oldest of their connected part) and the number of that part.
     *
     * @return array{array<int, int>, array<int, int>}
     */
    private function generations(FamilyGraph $graph, ?int $rootId): array
    {
        $generation = [];
        $component = [];
        $starts = $rootId !== null && $graph->has($rootId) ? [$rootId, ...$graph->ids] : $graph->ids;
        $number = 0;

        foreach ($starts as $start) {
            if (isset($generation[$start])) {
                continue;
            }
            $found = [$start => 0];
            $queue = [$start];
            while ($queue !== []) {
                $id = array_shift($queue);
                $steps = [
                    ...array_map(fn (int $other) => [$other, -1], $graph->parentsOf($id)),
                    ...array_map(fn (int $other) => [$other, 0], $graph->partnersOf($id)),
                    ...array_map(fn (int $other) => [$other, 1], $graph->childrenOf($id)),
                ];
                foreach ($steps as [$other, $step]) {
                    if (! isset($found[$other])) {
                        $found[$other] = $found[$id] + $step;
                        $queue[] = $other;
                    }
                }
            }
            $top = min($found);
            foreach ($found as $id => $value) {
                $generation[$id] = $value - $top;
                $component[$id] = $number;
            }
            $number++;
        }

        return [$generation, $component];
    }

    /**
     * Groups of people tied by marriages or common children, each in the order they stand in:
     * the person with the most partners in the middle, the first partner on the right, the second
     * on the left, further ones outside.
     *
     * @param  array<int, int>  $generation
     * @param  array<int, int>  $component
     * @return list<list<int>>
     */
    private function partnerGroups(FamilyGraph $graph, array $generation, array $component): array
    {
        $partners = [];
        foreach ($graph->ids as $id) {
            $partners[$id] = array_values(array_filter(
                $graph->partnersOf($id),
                fn (int $other) => $generation[$other] === $generation[$id] && $component[$other] === $component[$id],
            ));
        }

        $groups = [];
        $grouped = [];
        foreach ($graph->ids as $id) {
            if (isset($grouped[$id])) {
                continue;
            }
            $members = [$id];
            for ($i = 0; $i < count($members); $i++) {
                foreach ($partners[$members[$i]] as $other) {
                    if (! in_array($other, $members, true)) {
                        $members[] = $other;
                    }
                }
            }
            $hub = $members[0];
            foreach ($members as $member) {
                $better = [count($partners[$member]), $graph->isMan($member)]
                    <=> [count($partners[$hub]), $graph->isMan($hub)];
                $hub = $better > 0 ? $member : $hub;
            }

            $seen = [$hub => true];
            $left = [];
            $right = [];
            foreach ($partners[$hub] as $index => $partner) {
                if (isset($seen[$partner])) {
                    continue;
                }
                $chain = $this->chain($partner, $partners, $seen);
                if ($index % 2 === 0) {
                    $right = [...$right, ...$chain];
                } else {
                    $left = [...$left, ...$chain];
                }
            }

            $groups[] = [...array_reverse($left), $hub, ...$right];
            $grouped += array_fill_keys($members, true);
        }

        return $groups;
    }

    /**
     * @param  array<int, list<int>>  $partners
     * @param  array<int, true>  $seen
     * @return list<int>
     */
    private function chain(int $id, array $partners, array &$seen): array
    {
        $seen[$id] = true;
        $chain = [$id];
        foreach ($partners[$id] as $other) {
            if (! isset($seen[$other])) {
                $chain = [...$chain, ...$this->chain($other, $partners, $seen)];
            }
        }

        return $chain;
    }

    /**
     * A walk from the root's group: parents first, then children, eldest first.
     *
     * @param  list<list<int>>  $groups
     * @param  array<int, int>  $groupOf
     * @param  array<int, int>  $generation
     * @return list<list<int>> rows of group numbers
     */
    private function firstOrder(
        FamilyGraph $graph,
        array $groups,
        array $groupOf,
        array $generation,
        ?int $rootId,
    ): array {
        $rows = [];
        $visited = [];
        $stack = [];
        $starts = $rootId !== null && $graph->has($rootId) ? [$rootId, ...$graph->ids] : $graph->ids;

        foreach ($starts as $start) {
            $stack[] = $groupOf[$start];
            while ($stack !== []) {
                $group = array_pop($stack);
                if (isset($visited[$group])) {
                    continue;
                }
                $visited[$group] = true;
                $rows[$generation[$groups[$group][0]]][] = $group;

                $next = [];
                foreach ($groups[$group] as $member) {
                    foreach ($graph->parentsOf($member) as $parent) {
                        $next[] = $groupOf[$parent];
                    }
                }
                foreach ($groups[$group] as $member) {
                    foreach ($graph->childrenOf($member) as $child) {
                        $next[] = $groupOf[$child];
                    }
                }
                array_push($stack, ...array_reverse($next));
            }
        }
        ksort($rows);

        return array_values($rows);
    }

    /**
     * Sorts the groups of a row by the average place of their relatives in the neighbouring row
     * (parents when $byParents, children otherwise). Groups with no relatives there keep their
     * slots, brothers and sisters stand eldest first, and the parts of the tree that are not
     * connected never mix.
     *
     * @param  list<int>  $row  group numbers
     * @param  list<int>  $neighbourRow  group numbers
     * @param  list<list<int>>  $groups  changed in place when a group is turned around
     * @param  array<int, int>  $component
     * @return list<int>
     */
    private function sortRow(
        FamilyGraph $graph,
        array $row,
        array $neighbourRow,
        array &$groups,
        array $component,
        bool $byParents,
    ): array {
        $place = [];
        foreach ($neighbourRow as $group) {
            foreach ($groups[$group] as $member) {
                $place[$member] = count($place);
            }
        }

        $age = array_flip($graph->ids);
        $weights = [];
        $eldest = [];
        foreach ($row as $slot => $group) {
            $memberWeights = [];
            foreach ($groups[$group] as $member) {
                $relatives = $byParents ? $graph->parentsOf($member) : $graph->childrenOf($member);
                $places = array_values(array_intersect_key($place, array_flip($relatives)));
                if ($places !== []) {
                    $memberWeights[] = array_sum($places) / count($places);
                    $eldest[$slot] = min($eldest[$slot] ?? PHP_INT_MAX, $byParents ? $age[$member] : $slot);
                }
            }
            if ($memberWeights === []) {
                continue;
            }
            if ($byParents && $memberWeights[0] > $memberWeights[count($memberWeights) - 1]) {
                $groups[$group] = array_reverse($groups[$group]);
            }
            $weights[$slot] = array_sum($memberWeights) / count($memberWeights);
        }

        $runs = [];
        foreach (array_keys($weights) as $slot) {
            $runs[$component[$groups[$row[$slot]][0]]][] = $slot;
        }
        foreach ($runs as $slots) {
            $sorted = $slots;
            usort($sorted, fn (int $a, int $b) => [$weights[$a], $eldest[$a]] <=> [$weights[$b], $eldest[$b]]);
            $moved = array_map(fn (int $slot) => $row[$slot], $sorted);
            foreach ($slots as $index => $slot) {
                $row[$slot] = $moved[$index];
            }
        }

        return array_values($row);
    }
}
