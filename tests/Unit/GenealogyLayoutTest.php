<?php

use App\Genealogy\FamilyGraph;
use App\Genealogy\Layout\Line;
use App\Genealogy\Layout\PlacedPerson;
use App\Genealogy\Layout\TreeDrawing;
use App\Genealogy\Layout\TreeLayout;
use App\Genealogy\MarriageEdge;

/**
 * Tests for {@see TreeLayout}: boxes never overlap, children stand below their
 * parents, couples stand side by side and the lines meet the boxes.
 *
 * @author Mariusz Waloszczyk
 */
function genealogyLink(int $child, int $parent): array
{
    return ['child' => $child, 'parent' => $parent];
}

/**
 * Four generations: grandfather (2) married twice (3, then 1), the other grandfather (4) with an
 * unknown wife (5), parents 6 and 7, brother 8, me 9 with wife 10, children 11 and 12.
 */
function genealogySmallFamily(): FamilyGraph
{
    return new FamilyGraph(
        [2, 3, 4, 5, 1, 6, 7, 8, 9, 10, 11, 12],
        [
            genealogyLink(6, 2), genealogyLink(6, 3), genealogyLink(7, 4), genealogyLink(7, 5),
            genealogyLink(8, 6), genealogyLink(8, 7), genealogyLink(9, 6), genealogyLink(9, 7),
            genealogyLink(11, 9), genealogyLink(11, 10), genealogyLink(12, 9), genealogyLink(12, 10),
        ],
        [
            new MarriageEdge(1, 2, 3, 1936, 1951), new MarriageEdge(2, 2, 1, 1954),
            new MarriageEdge(3, 6, 7, 1973), new MarriageEdge(4, 9, 10),
        ],
        [2, 4, 6, 8, 9, 11],
    );
}

/**
 * A wide family: every couple has $children children, every child marries somebody
 * from outside (whose parents are in the tree too) for $depth generations.
 */
function genealogyWideFamily(int $children, int $depth): FamilyGraph
{
    $ids = [1, 2];
    $links = [];
    $edges = [new MarriageEdge(1, 1, 2)];
    $men = [1];
    $couples = [[1, 2]];

    for ($generation = 0; $generation < $depth; $generation++) {
        $next = [];
        foreach ($couples as [$father, $mother]) {
            for ($i = 0; $i < $children; $i++) {
                $child = count($ids) + 1;
                array_push($ids, $child, $child + 1, $child + 2, $child + 3);
                array_push($men, $child, $child + 2);
                array_push(
                    $links,
                    genealogyLink($child, $father),
                    genealogyLink($child, $mother),
                    genealogyLink($child + 1, $child + 2),
                    genealogyLink($child + 1, $child + 3),
                );
                $edges[] = new MarriageEdge(count($edges) + 1, $child, $child + 1);
                $edges[] = new MarriageEdge(count($edges) + 1, $child + 2, $child + 3);
                $next[] = [$child, $child + 1];
            }
        }
        $couples = $next;
    }

    return new FamilyGraph($ids, $links, $edges, $men);
}

function genealogyOverlaps(TreeDrawing $drawing): int
{
    $boxes = array_values($drawing->people);
    $overlaps = 0;
    foreach ($boxes as $i => $a) {
        foreach (array_slice($boxes, $i + 1) as $b) {
            $apartAcross = abs($a->x - $b->x) >= TreeLayout::CARD_WIDTH;
            $apartDown = abs($a->y - $b->y) >= TreeLayout::CARD_HEIGHT;
            $overlaps += $apartAcross || $apartDown ? 0 : 1;
        }
    }

    return $overlaps;
}

/**
 * Whether a line ends on the edge of the box (or passes its side at mid height).
 */
function genealogyTouches(TreeDrawing $drawing, PlacedPerson $box, callable $test): bool
{
    return array_filter($drawing->lines, fn (Line $line) => $test($line, $box)) !== [];
}

dataset('family shapes', [
    'four generations with a second marriage' => [fn () => genealogySmallFamily(), 9],
    'three children a couple, three generations' => [fn () => genealogyWideFamily(3, 3), 1],
    'six children a couple, two generations' => [fn () => genealogyWideFamily(6, 2), 1],
    'two children a couple, five generations' => [fn () => genealogyWideFamily(2, 5), 1],
]);

test('boxes never overlap', function (Closure $family, int $root) {
    $drawing = (new TreeLayout)->arrange($family(), $root);

    expect(genealogyOverlaps($drawing))->toBe(0);
})->with('family shapes');

test('every child stands below both parents', function (Closure $family, int $root) {
    $graph = $family();
    $drawing = (new TreeLayout)->arrange($graph, $root);

    foreach ($graph->ids as $id) {
        foreach ($graph->parentsOf($id) as $parent) {
            expect($drawing->people[$id]->y)
                ->toBeGreaterThanOrEqual($drawing->people[$parent]->y + TreeLayout::CARD_HEIGHT);
        }
    }
})->with('family shapes');

test('a married couple stands in one row with nobody between them', function (Closure $family, int $root) {
    $graph = $family();
    $drawing = (new TreeLayout)->arrange($graph, $root);

    foreach ($graph->couples() as $couple) {
        $a = $drawing->people[$couple['a']];
        $b = $drawing->people[$couple['b']];
        $between = array_filter($drawing->people, fn (PlacedPerson $box) => $box->y === $a->y
            && $box->x > min($a->x, $b->x) && $box->x < max($a->x, $b->x));

        expect($a->y)->toBe($b->y)->and($between)->toBe([]);
    }
})->with('family shapes');

test('the small family is drawn the way the design shows it', function () {
    $drawing = (new TreeLayout)->arrange(genealogySmallFamily(), 9);
    $x = fn (int $id) => $drawing->people[$id]->x;
    $middle = fn (int $a, int $b) => ($x($a) + $x($b)) / 2;

    expect($drawing->generations)->toBe(4)
        ->and([$x(1) < $x(2), $x(2) < $x(3), $x(3) < $x(4), $x(4) < $x(5)])->toBe([true, true, true, true])
        ->and([$x(8) < $x(9), $x(9) < $x(10)])->toBe([true, true])
        ->and(abs($x(6) - $middle(2, 3)))->toBeLessThanOrEqual(1)
        ->and(abs($x(7) - $middle(4, 5)))->toBeLessThanOrEqual(1)
        ->and(abs($middle(8, 9) - $middle(6, 7)))->toBeLessThanOrEqual(1)
        ->and(abs($middle(11, 12) - $middle(9, 10)))->toBeLessThanOrEqual(1)
        ->and(array_map(fn ($knot) => $knot->number, $drawing->knots))->toEqualCanonicalizing([1, 2]);
});

test('lines reach the top of every child and leave from between the parents', function () {
    $graph = genealogySmallFamily();
    $drawing = (new TreeLayout)->arrange($graph, 9);
    $half = intdiv(TreeLayout::CARD_WIDTH, 2);

    foreach ($graph->ids as $id) {
        if ($graph->parentsOf($id) !== []) {
            $reached = genealogyTouches(
                $drawing,
                $drawing->people[$id],
                fn (Line $line, PlacedPerson $box) => $line->y2 === $box->y
                    && $line->x2 === $box->x + $half && $line->x1 === $line->x2 && $line->y1 < $line->y2,
            );

            expect($reached)->toBeTrue();
        }
    }

    $father = $drawing->people[6];
    $mother = $drawing->people[7];
    $joined = genealogyTouches($drawing, $father, fn (Line $line, PlacedPerson $box) => $line->y1 === $line->y2
        && $line->x1 === $box->x + TreeLayout::CARD_WIDTH && $line->x2 === $mother->x);

    expect($joined)->toBeTrue();
});

test('a third marriage, a single parent and people left without connections are all placed', function () {
    $graph = new FamilyGraph(
        [1, 2, 3, 4, 5, 6, 7, 8, 9],
        [genealogyLink(5, 1), genealogyLink(5, 2), genealogyLink(6, 1), genealogyLink(6, 4), genealogyLink(7, 6)],
        [new MarriageEdge(1, 1, 2, 1950), new MarriageEdge(2, 1, 3, 1960), new MarriageEdge(3, 1, 4, 1970)],
        [1],
    );
    $drawing = (new TreeLayout)->arrange($graph, 5);

    expect($drawing->people)->toHaveCount(9)
        ->and(genealogyOverlaps($drawing))->toBe(0)
        ->and(array_map(fn ($knot) => $knot->number, $drawing->knots))->toEqualCanonicalizing([1, 2, 3])
        ->and($drawing->people[7]->y)->toBeGreaterThan($drawing->people[6]->y);
});

test('an empty tree gives an empty drawing', function () {
    $drawing = (new TreeLayout)->arrange(new FamilyGraph([]));

    expect($drawing->people)->toBe([])->and($drawing->width)->toBe(0);
});
