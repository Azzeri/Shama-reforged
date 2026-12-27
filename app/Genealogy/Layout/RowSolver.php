<?php

declare(strict_types=1);

namespace App\Genealogy\Layout;

/**
 * Places the boxes of one row: as close to the wished positions as possible (least
 * squares) while keeping their order and the smallest distances between neighbours.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class RowSolver
{
    /**
     * @param  list<float>  $wished  wished centre of every box, in the row's order
     * @param  list<float>  $distances  smallest distance between the centres of box i and box i + 1
     * @return list<float>
     */
    public function solve(array $wished, array $distances): array
    {
        $offsets = [];
        $offset = 0.0;
        foreach ($wished as $index => $_) {
            $offset += $index === 0 ? 0.0 : $distances[$index - 1];
            $offsets[] = $offset;
        }

        /** @var list<array{sum: float, count: int}> $blocks */
        $blocks = [];
        foreach ($wished as $index => $value) {
            $blocks[] = ['sum' => $value - $offsets[$index], 'count' => 1];
            while (count($blocks) > 1) {
                $last = $blocks[count($blocks) - 1];
                $previous = $blocks[count($blocks) - 2];
                if ($previous['sum'] / $previous['count'] <= $last['sum'] / $last['count']) {
                    break;
                }
                array_splice($blocks, -2, 2, [[
                    'sum' => $previous['sum'] + $last['sum'],
                    'count' => $previous['count'] + $last['count'],
                ]]);
            }
        }

        $placed = [];
        foreach ($blocks as $block) {
            for ($i = 0; $i < $block['count']; $i++) {
                $placed[] = $block['sum'] / $block['count'] + $offsets[count($placed)];
            }
        }

        return $placed;
    }
}
