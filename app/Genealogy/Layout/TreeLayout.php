<?php

declare(strict_types=1);

namespace App\Genealogy\Layout;

use App\Genealogy\FamilyGraph;

/**
 * Lays the whole family out as a drawing: generations in rows, couples side by side,
 * children under their parents, and the lines that connect them. Boxes never overlap.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class TreeLayout
{
    public const CARD_WIDTH = 184;

    public const CARD_HEIGHT = 72;

    public const PARTNER_GAP = 32;

    public const SIBLING_GAP = 36;

    public const STRANGER_GAP = 60;

    /** Free space kept above and below every row for the "add" hints. */
    public const HINT_SPACE = 30;

    private const BELOW_PARENTS = 50;

    private const LANE = 10;

    private const LANE_CLEARANCE = 12;

    private const KNOT_DROP = 12;

    private const ARC_RISE = 18;

    private const ARC_INSET = 24;

    /** A child this close to straight under its parents gets a straight line. */
    private const SNAP = 2;

    /** A divorce mark on a line over the boxes stands this far from the marriage number. */
    private const BREAK_SHIFT = 22;

    /**
     * Constructor
     */
    public function __construct(
        private RowOrder $order = new RowOrder,
        private HorizontalPlacement $placement = new HorizontalPlacement,
    ) {}

    /**
     * @param  int|null  $rootId  the person the tree is built around (their part comes first)
     */
    public function arrange(FamilyGraph $graph, ?int $rootId = null): TreeDrawing
    {
        if ($graph->ids === []) {
            return new TreeDrawing;
        }

        $rows = $this->order->rows($graph, $rootId);
        $centres = $this->placement->place($graph, $rows);
        $leftmost = min([PHP_FLOAT_MAX, ...$centres]);

        $x = [];
        $rowOf = [];
        $index = [];
        foreach ($rows as $number => $row) {
            foreach ($row as $place => $id) {
                $x[$id] = (int) round($centres[$id] - $leftmost) + intdiv(self::CARD_WIDTH, 2);
                $rowOf[$id] = $number;
                $index[$id] = $place;
            }
        }

        $buses = $this->buses($graph, $x, $rowOf, $index);
        $lanes = $this->lanes($buses, count($rows));
        $top = $this->rowTops($buses, $lanes, count($rows));

        $people = [];
        foreach ($x as $id => $centre) {
            $people[$id] = new PlacedPerson($id, $centre - intdiv(self::CARD_WIDTH, 2), $top[$rowOf[$id]], $rowOf[$id]);
        }

        [$coupleLines, $knots, $breaks] = $this->couples($graph, $x, $rowOf, $index, $top);

        return new TreeDrawing(
            $people,
            [...$coupleLines, ...$this->familyLines($buses, $lanes, $top)],
            $knots,
            max([0, ...$x]) + intdiv(self::CARD_WIDTH, 2),
            $top[count($rows) - 1] + self::CARD_HEIGHT,
            count($rows),
            $breaks,
        );
    }

    /**
     * For every family with children in a row below: where the line leaves the parents
     * and which children it reaches in which row.
     *
     * @param  array<int, int>  $x
     * @param  array<int, int>  $rowOf
     * @param  array<int, int>  $index
     * @return list<array{row: int, from: int, fromRow: int, middle: bool, children: list<int>, left: int, right: int}>
     */
    private function buses(FamilyGraph $graph, array $x, array $rowOf, array $index): array
    {
        $buses = [];
        foreach ($graph->families() as $family) {
            $parents = $family->parents;
            $sideBySide = count($parents) === 2
                && $rowOf[$parents[0]] === $rowOf[$parents[1]]
                && abs($index[$parents[0]] - $index[$parents[1]]) === 1;

            if ($sideBySide) {
                $from = intdiv($x[$parents[0]] + $x[$parents[1]], 2);
                $fromRow = $rowOf[$parents[0]];
            } else {
                usort($parents, fn (int $a, int $b) => [-$rowOf[$a], count($graph->partnersOf($a))]
                    <=> [-$rowOf[$b], count($graph->partnersOf($b))]);
                $from = $x[$parents[0]];
                $fromRow = $rowOf[$parents[0]];
            }

            $byRow = [];
            foreach ($family->children as $child) {
                if ($rowOf[$child] > $fromRow) {
                    $byRow[$rowOf[$child]][] = abs($x[$child] - $from) <= self::SNAP ? $from : $x[$child];
                }
            }
            foreach ($byRow as $row => $children) {
                $buses[] = [
                    'row' => $row,
                    'from' => $from,
                    'fromRow' => $fromRow,
                    'middle' => $sideBySide,
                    'children' => $children,
                    'left' => min($from, ...$children),
                    'right' => max($from, ...$children),
                ];
            }
        }

        return $buses;
    }

    /**
     * Horizontal lines of different families between the same two rows get heights of
     * their own when they would run into each other.
     *
     * @param  list<array{row: int, left: int, right: int}>  $buses
     * @return array<int, int> lane by bus number
     */
    private function lanes(array $buses, int $rowCount): array
    {
        $lanes = [];
        for ($row = 1; $row < $rowCount; $row++) {
            $inRow = array_filter($buses, fn (array $bus) => $bus['row'] === $row);
            uasort($inRow, fn (array $a, array $b) => $a['left'] <=> $b['left']);
            $ends = [];
            foreach ($inRow as $number => $bus) {
                $lane = 0;
                while (isset($ends[$lane]) && $bus['left'] < $ends[$lane] + self::LANE_CLEARANCE) {
                    $lane++;
                }
                $ends[$lane] = $bus['right'];
                $lanes[$number] = $lane;
            }
        }

        return $lanes;
    }

    /**
     * @param  list<array{row: int}>  $buses
     * @param  array<int, int>  $lanes
     * @return list<int> top of every row
     */
    private function rowTops(array $buses, array $lanes, int $rowCount): array
    {
        $extra = array_fill(0, $rowCount, 0);
        foreach ($buses as $number => $bus) {
            $extra[$bus['row']] = max($extra[$bus['row']], $lanes[$number] * self::LANE);
        }

        $top = [0];
        for ($row = 1; $row < $rowCount; $row++) {
            $top[] = $top[$row - 1] + self::CARD_HEIGHT + self::BELOW_PARENTS + $extra[$row] + self::HINT_SPACE;
        }

        return $top;
    }

    /**
     * @param  list<array{
     *     row: int, from: int, fromRow: int, middle: bool, children: list<int>, left: int, right: int
     * }>  $buses
     * @param  array<int, int>  $lanes
     * @param  list<int>  $top
     * @return list<Line>
     */
    private function familyLines(array $buses, array $lanes, array $top): array
    {
        $lines = [];
        foreach ($buses as $number => $bus) {
            $y = $top[$bus['row']] - self::HINT_SPACE - $lanes[$number] * self::LANE;
            $start = $top[$bus['fromRow']] + ($bus['middle'] ? intdiv(self::CARD_HEIGHT, 2) : self::CARD_HEIGHT);

            $lines[] = new Line($bus['from'], $start, $bus['from'], $y);
            if ($bus['left'] < $bus['right']) {
                $lines[] = new Line($bus['left'], $y, $bus['right'], $y);
            }
            foreach ($bus['children'] as $child) {
                $lines[] = new Line($child, $y, $child, $top[$bus['row']]);
            }
        }

        return $lines;
    }

    /**
     * Lines between partners. Neighbours are joined at the middle of their boxes; a partner
     * who could not stand next to the person (a third marriage) is reached by a line over the boxes.
     *
     * @param  array<int, int>  $x
     * @param  array<int, int>  $rowOf
     * @param  array<int, int>  $index
     * @param  list<int>  $top
     * @return array{list<Line>, list<Knot>, list<BreakMark>}
     */
    private function couples(FamilyGraph $graph, array $x, array $rowOf, array $index, array $top): array
    {
        $half = intdiv(self::CARD_WIDTH, 2);
        $lines = [];
        $knots = [];
        $breaks = [];

        foreach ($graph->couples() as $couple) {
            [$left, $right] = $x[$couple['a']] <= $x[$couple['b']]
                ? [$couple['a'], $couple['b']]
                : [$couple['b'], $couple['a']];
            if ($rowOf[$left] !== $rowOf[$right]) {
                continue;
            }
            $y = $top[$rowOf[$left]];
            $knotX = intdiv($x[$left] + $x[$right], 2);
            $edge = $couple['marriage'];
            $style = $edge === null ? LineStyle::Solid : LineStyle::of($edge->status);
            $numbered = $edge !== null
                && max(count($graph->marriagesOf($left)), count($graph->marriagesOf($right))) > 1;

            if ($index[$right] - $index[$left] === 1) {
                $middle = $y + intdiv(self::CARD_HEIGHT, 2);
                $lines[] = new Line($x[$left] + $half, $middle, $x[$right] - $half, $middle, $style);
                $knotY = $y + self::KNOT_DROP;
                $break = new BreakMark($knotX, $middle);
            } else {
                $leftIsHub = count($graph->partnersOf($left)) >= count($graph->partnersOf($right));
                $fromX = $leftIsHub ? $x[$left] + $half - self::ARC_INSET : $x[$left];
                $toX = $leftIsHub ? $x[$right] : $x[$right] - $half + self::ARC_INSET;
                $knotY = $y - self::ARC_RISE;
                $lines[] = new Line($fromX, $y, $fromX, $knotY, $style);
                $lines[] = new Line($fromX, $knotY, $toX, $knotY, $style);
                $lines[] = new Line($toX, $knotY, $toX, $y, $style);
                $break = new BreakMark($knotX + ($numbered ? self::BREAK_SHIFT : 0), $knotY);
            }

            if ($style === LineStyle::Dashed) {
                $breaks[] = $break;
            }
            if ($numbered) {
                $leftMarriedMore = count($graph->marriagesOf($left)) >= count($graph->marriagesOf($right));
                $knots[] = new Knot($knotX, $knotY, $graph->ordinalOf($edge, $leftMarriedMore ? $left : $right));
            }
        }

        return [$lines, $knots, $breaks];
    }
}
