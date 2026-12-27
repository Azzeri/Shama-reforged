<?php

declare(strict_types=1);

namespace App\Genealogy\Layout;

use App\Genealogy\Family;
use App\Genealogy\FamilyGraph;

/**
 * Gives every box of the ordered rows its horizontal place. Rows are walked up
 * (parents move over their children) and down (children move under their parents,
 * a partner from outside stays next to their spouse) a number of times; the last
 * walk goes down, so lines from parents to children are straight wherever there is room.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class HorizontalPlacement
{
    private const SWEEPS = 12;

    /**
     * Constructor
     */
    public function __construct(private RowSolver $solver = new RowSolver) {}

    /**
     * @param  list<list<int>>  $rows
     * @return array<int, float> centre of every box by person id
     */
    public function place(FamilyGraph $graph, array $rows): array
    {
        $rowOf = [];
        $x = [];
        $distances = [];
        foreach ($rows as $number => $row) {
            $distances[$number] = [];
            foreach ($row as $index => $id) {
                $rowOf[$id] = $number;
                if ($index > 0) {
                    $distances[$number][] = $this->distance($graph, $row[$index - 1], $id);
                }
                $x[$id] = $index === 0 ? 0.0 : $x[$row[$index - 1]] + $distances[$number][$index - 1];
            }
        }
        $families = $graph->families();

        for ($sweep = 0; $sweep < self::SWEEPS; $sweep++) {
            for ($number = count($rows) - 2; $number >= 0; $number--) {
                $wished = $this->overChildren($graph, $families, $rows[$number], $number, $rowOf, $x);
                $x = $this->settle($rows[$number], $wished, $distances[$number]) + $x;
            }
            for ($number = 1; $number < count($rows); $number++) {
                $wished = $this->underParents($graph, $families, $rows[$number], $number, $rowOf, $x, $distances);
                $x = $this->settle($rows[$number], $wished, $distances[$number]) + $x;
            }
        }

        return $x;
    }

    /**
     * Smallest distance between the centres of two boxes standing next to each other.
     */
    public function distance(FamilyGraph $graph, int $left, int $right): float
    {
        if ($graph->arePartners($left, $right)) {
            return TreeLayout::CARD_WIDTH + TreeLayout::PARTNER_GAP;
        }
        foreach ([$left, ...$graph->partnersOf($left)] as $a) {
            foreach ([$right, ...$graph->partnersOf($right)] as $b) {
                if ($graph->areSiblings($a, $b)) {
                    return TreeLayout::CARD_WIDTH + TreeLayout::SIBLING_GAP;
                }
            }
        }

        return TreeLayout::CARD_WIDTH + TreeLayout::STRANGER_GAP;
    }

    /**
     * @param  list<int>  $row
     * @param  array<int, float>  $wished
     * @param  list<float>  $distances
     * @return array<int, float>
     */
    private function settle(array $row, array $wished, array $distances): array
    {
        $placed = $this->solver->solve(array_map(fn (int $id) => $wished[$id], $row), $distances);

        return array_combine($row, $placed);
    }

    /**
     * Wishes of a row when parents follow their children: every couple moves, as it stands,
     * so that its middle is over the middle of its children.
     *
     * @param  list<Family>  $families
     * @param  list<int>  $row
     * @param  array<int, int>  $rowOf
     * @param  array<int, float>  $x
     * @return array<int, float>
     */
    private function overChildren(
        FamilyGraph $graph,
        array $families,
        array $row,
        int $number,
        array $rowOf,
        array $x,
    ): array {
        $shifts = [];
        foreach ($families as $family) {
            $children = array_filter($family->children, fn (int $child) => $rowOf[$child] > $number);
            $parents = array_filter($family->parents, fn (int $parent) => $rowOf[$parent] === $number);
            if ($children === [] || count($parents) !== count($family->parents)) {
                continue;
            }
            $places = array_map(fn (int $child) => $x[$child], $children);
            $shift = (min($places) + max($places)) / 2 - $this->middle($family->parents, $x);
            foreach ($parents as $parent) {
                $shifts[$parent][] = $shift;
            }
        }

        $shift = array_map(fn (array $own) => array_sum($own) / count($own), $shifts);
        $shift = $this->passToPartners($graph, $row, $shift, 0.0);

        $wished = [];
        foreach ($row as $id) {
            $wished[$id] = $x[$id] + ($shift[$id] ?? 0.0);
        }

        return $wished;
    }

    /**
     * Wishes of a row when children follow their parents: brothers and sisters stand as tight as the
     * row allows with their middle under the middle of the parents; partners who have no parents in
     * the tree stand right next to their spouse.
     *
     * @param  list<Family>  $families
     * @param  list<int>  $row
     * @param  array<int, int>  $rowOf
     * @param  array<int, float>  $x
     * @param  array<int, list<float>>  $distances
     * @return array<int, float>
     */
    private function underParents(
        FamilyGraph $graph,
        array $families,
        array $row,
        int $number,
        array $rowOf,
        array $x,
        array $distances,
    ): array {
        $index = array_flip($row);
        $wished = [];
        foreach ($families as $family) {
            $children = array_values(array_filter($family->children, fn (int $child) => $rowOf[$child] === $number));
            $parents = array_values(array_filter($family->parents, fn (int $parent) => $rowOf[$parent] < $number));
            if ($children === [] || $parents === []) {
                continue;
            }
            usort($children, fn (int $a, int $b) => $index[$a] <=> $index[$b]);

            $offsets = [];
            $offset = 0.0;
            for ($i = $index[$children[0]]; $i <= $index[$children[count($children) - 1]]; $i++) {
                $offset += $i === $index[$children[0]] ? 0.0 : $distances[$number][$i - 1];
                $offsets[$row[$i]] = $offset;
            }
            $start = $this->middle($parents, $x) - $offset / 2;
            foreach ($children as $child) {
                $wished[$child] = $start + $offsets[$child];
            }
        }

        $wished = $this->passToPartners($graph, $row, $wished, null, $distances[$number]);
        foreach ($row as $id) {
            $wished[$id] ??= $x[$id];
        }

        return $wished;
    }

    /**
     * Hands a value on to the partners standing right next to a person who has one: unchanged
     * (a shift) or moved by the distance between the two boxes (a place).
     *
     * @param  list<int>  $row
     * @param  array<int, float>  $values
     * @param  list<float>|null  $distances  given when the values are places
     * @return array<int, float>
     */
    private function passToPartners(
        FamilyGraph $graph,
        array $row,
        array $values,
        ?float $same,
        ?array $distances = null,
    ): array {
        $count = count($row);
        for ($i = 1; $i < $count; $i++) {
            [$from, $to] = [$row[$i - 1], $row[$i]];
            if (! isset($values[$to]) && isset($values[$from]) && $graph->arePartners($from, $to)) {
                $values[$to] = $values[$from] + ($same ?? $distances[$i - 1] ?? 0.0);
            }
        }
        for ($i = $count - 2; $i >= 0; $i--) {
            [$from, $to] = [$row[$i + 1], $row[$i]];
            if (! isset($values[$to]) && isset($values[$from]) && $graph->arePartners($from, $to)) {
                $values[$to] = $values[$from] - ($same ?? $distances[$i] ?? 0.0);
            }
        }

        return $values;
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int, float>  $x
     */
    private function middle(array $ids, array $x): float
    {
        return array_sum(array_map(fn (int $id) => $x[$id], $ids)) / count($ids);
    }
}
