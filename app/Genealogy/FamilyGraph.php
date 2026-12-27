<?php

declare(strict_types=1);

namespace App\Genealogy;

/**
 * The whole family as plain numbers: who is whose parent and who married whom.
 * Everything else (siblings, partners, ancestors, families) is worked out from that.
 *
 * @author Mariusz Waloszczyk
 */
final readonly class FamilyGraph
{
    /** @var array<int, list<int>> */
    private array $parents;

    /** @var array<int, list<int>> */
    private array $children;

    /** @var array<int, list<MarriageEdge>> */
    private array $marriages;

    /** @var array<int, true> */
    private array $men;

    /**
     * Constructor
     *
     * @param  list<int>  $ids  everybody, eldest first: children and siblings are listed in this order
     * @param  list<array{child: int, parent: int}>  $links
     * @param  list<MarriageEdge>  $edges
     * @param  list<int>  $men  people shown on the left of their partner
     */
    public function __construct(public array $ids, array $links = [], array $edges = [], array $men = [])
    {
        $order = array_flip($ids);
        $parents = array_fill_keys($ids, []);
        $children = array_fill_keys($ids, []);
        $marriages = array_fill_keys($ids, []);
        $this->men = array_fill_keys($men, true);

        foreach ($links as $link) {
            if (isset($order[$link['child']], $order[$link['parent']])) {
                $parents[$link['child']][] = $link['parent'];
                $children[$link['parent']][] = $link['child'];
            }
        }
        foreach ($edges as $edge) {
            if (isset($order[$edge->a], $order[$edge->b])) {
                $marriages[$edge->a][] = $edge;
                $marriages[$edge->b][] = $edge;
            }
        }
        foreach ($ids as $id) {
            usort($parents[$id], fn (int $a, int $b) => [! isset($this->men[$a]), $order[$a]]
                <=> [! isset($this->men[$b]), $order[$b]]);
            usort($children[$id], fn (int $a, int $b) => $order[$a] <=> $order[$b]);
            $dated = ! in_array(null, array_map(fn (MarriageEdge $edge) => $edge->startYear, $marriages[$id]), true);
            usort($marriages[$id], fn (MarriageEdge $a, MarriageEdge $b) => [$dated ? $a->startYear : 0, $a->id]
                <=> [$dated ? $b->startYear : 0, $b->id]);
        }

        $this->parents = $parents;
        $this->children = $children;
        $this->marriages = $marriages;
    }

    public function has(int $id): bool
    {
        return isset($this->parents[$id]);
    }

    public function isMan(int $id): bool
    {
        return isset($this->men[$id]);
    }

    /** @return list<int> */
    public function parentsOf(int $id): array
    {
        return $this->parents[$id] ?? [];
    }

    /** @return list<int> */
    public function childrenOf(int $id): array
    {
        return $this->children[$id] ?? [];
    }

    /**
     * Marriages of a person, the first one first: by wedding year when every one
     * of them has it, otherwise in the order they were written down.
     *
     * @return list<MarriageEdge>
     */
    public function marriagesOf(int $id): array
    {
        return $this->marriages[$id] ?? [];
    }

    /**
     * Which marriage in a row this one is for the person (1 = the first).
     */
    public function ordinalOf(MarriageEdge $edge, int $id): int
    {
        foreach ($this->marriagesOf($id) as $index => $candidate) {
            if ($candidate->id === $edge->id) {
                return $index + 1;
            }
        }

        return 1;
    }

    /**
     * Husbands and wives first (in the order of the marriages), then the other
     * parents of the person's children.
     *
     * @return list<int>
     */
    public function partnersOf(int $id): array
    {
        $partners = array_map(fn (MarriageEdge $edge) => $edge->partnerOf($id), $this->marriagesOf($id));
        foreach ($this->childrenOf($id) as $child) {
            foreach ($this->parentsOf($child) as $parent) {
                if ($parent !== $id) {
                    $partners[] = $parent;
                }
            }
        }

        return array_values(array_unique($partners));
    }

    public function arePartners(int $a, int $b): bool
    {
        return in_array($b, $this->partnersOf($a), true);
    }

    /**
     * Everybody who shares a parent with the person, eldest first.
     *
     * @return list<int>
     */
    public function siblingsOf(int $id): array
    {
        $siblings = [];
        foreach ($this->parentsOf($id) as $parent) {
            foreach ($this->childrenOf($parent) as $child) {
                if ($child !== $id) {
                    $siblings[$child] = true;
                }
            }
        }

        return array_values(array_filter($this->ids, fn (int $other) => isset($siblings[$other])));
    }

    public function areSiblings(int $a, int $b): bool
    {
        return $a !== $b && array_intersect($this->parentsOf($a), $this->parentsOf($b)) !== [];
    }

    /**
     * Children the person has with the given partner; with no partner given,
     * the children who have no other parent.
     *
     * @return list<int>
     */
    public function childrenWith(int $id, ?int $partner): array
    {
        return array_values(array_filter($this->childrenOf($id), function (int $child) use ($id, $partner) {
            $others = array_values(array_diff($this->parentsOf($child), [$id]));

            return $partner === null ? $others === [] : $others === [$partner];
        }));
    }

    /**
     * @return list<int>
     */
    public function neighboursOf(int $id): array
    {
        return array_values(array_unique([
            ...$this->parentsOf($id),
            ...$this->childrenOf($id),
            ...array_map(fn (MarriageEdge $edge) => $edge->partnerOf($id), $this->marriagesOf($id)),
        ]));
    }

    public function isAncestor(int $ancestor, int $of): bool
    {
        $queue = $this->parentsOf($of);
        $seen = [];
        while ($queue !== []) {
            $current = array_pop($queue);
            if ($current === $ancestor) {
                return true;
            }
            if (! isset($seen[$current])) {
                $seen[$current] = true;
                array_push($queue, ...$this->parentsOf($current));
            }
        }

        return false;
    }

    /**
     * Everybody who can be reached from the person through parents, children and
     * marriages, the person included; people on the $without list are walls.
     *
     * @param  list<int>  $without
     * @return list<int>
     */
    public function reachableFrom(int $id, array $without = []): array
    {
        $seen = array_fill_keys($without, false);
        $seen[$id] = true;
        $queue = [$id];
        while ($queue !== []) {
            foreach ($this->neighboursOf(array_pop($queue)) as $next) {
                if (! isset($seen[$next])) {
                    $seen[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        return array_keys(array_filter($seen));
    }

    /**
     * Groups of children with the same parents.
     *
     * @return list<Family>
     */
    public function families(): array
    {
        $groups = [];
        foreach ($this->ids as $id) {
            $parents = $this->parentsOf($id);
            if ($parents !== []) {
                $sorted = $parents;
                sort($sorted);
                $key = implode('-', $sorted);
                $groups[$key] ??= ['parents' => $parents, 'children' => []];
                $groups[$key]['children'][] = $id;
            }
        }

        return array_map(
            fn (array $group) => new Family($group['parents'], $group['children']),
            array_values($groups),
        );
    }

    /**
     * Every pair drawn as a couple: marriages, then parents of a common child who never married.
     *
     * @return list<array{a: int, b: int, marriage: ?MarriageEdge}>
     */
    public function couples(): array
    {
        $couples = [];
        foreach ($this->ids as $id) {
            foreach ($this->marriagesOf($id) as $edge) {
                $couples[$this->pairKey($edge->a, $edge->b)] ??= [
                    'a' => $edge->a,
                    'b' => $edge->b,
                    'marriage' => $edge,
                ];
            }
        }
        foreach ($this->families() as $family) {
            if (count($family->parents) === 2) {
                [$a, $b] = $family->parents;
                $couples[$this->pairKey($a, $b)] ??= ['a' => $a, 'b' => $b, 'marriage' => null];
            }
        }

        return array_values($couples);
    }

    private function pairKey(int $a, int $b): string
    {
        return min($a, $b).'-'.max($a, $b);
    }
}
