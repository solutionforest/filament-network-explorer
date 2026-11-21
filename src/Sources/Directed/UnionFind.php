<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources\Directed;

/**
 * Disjoint-set structure used to compute connected communities.
 *
 * Communities are the connected components of the undirected projection of a
 * directed graph: two people share a community when any chain of follows (in
 * either direction) connects them. The structure stores one entry per node and
 * is fed the edges in chunks, so memory grows with nodes, not with the graph
 * walk depth.
 */
final class UnionFind
{
    /** @var array<string, string> */
    private array $parent = [];

    /** @var array<string, int> */
    private array $rank = [];

    public function add(string $node): void
    {
        if (isset($this->parent[$node])) {
            return;
        }

        $this->parent[$node] = $node;
        $this->rank[$node] = 0;
    }

    public function find(string $node): string
    {
        $this->add($node);
        $root = $node;

        while ($this->parent[$root] !== $root) {
            $root = $this->parent[$root];
        }

        while ($this->parent[$node] !== $root) {
            $next = $this->parent[$node];
            $this->parent[$node] = $root;
            $node = $next;
        }

        return $root;
    }

    public function union(string $left, string $right): void
    {
        $leftRoot = $this->find($left);
        $rightRoot = $this->find($right);

        if ($leftRoot === $rightRoot) {
            return;
        }

        $leftRank = $this->rank[$leftRoot];
        $rightRank = $this->rank[$rightRoot];

        if ($leftRank < $rightRank) {
            $this->parent[$leftRoot] = $rightRoot;
        } elseif ($leftRank > $rightRank) {
            $this->parent[$rightRoot] = $leftRoot;
        } else {
            $this->parent[$rightRoot] = $leftRoot;
            $this->rank[$leftRoot] = $leftRank + 1;
        }
    }

    /**
     * Every node grouped by its component root.
     *
     * @return array<string, list<string>>
     */
    public function groups(): array
    {
        $groups = [];

        foreach (array_keys($this->parent) as $node) {
            $node = (string) $node;
            $groups[$this->find($node)][] = $node;
        }

        return $groups;
    }
}
