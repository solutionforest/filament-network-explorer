<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * A connected group in a directed graph.
 *
 * Communities are computed on the undirected projection of the edges, so two
 * people belong to the same community when any chain of follows connects them.
 */
final readonly class FollowCommunity
{
    /**
     * @param  list<FollowNode>  $members  a bounded sample, highest in-degree first
     */
    public function __construct(
        public string $id,
        public int $size = 0,
        public int $edgeCount = 0,
        public int $mutualEdgeCount = 0,
        public int $maxInDegree = 0,
        public array $members = [],
    ) {}

    /**
     * Edge density between 0 and 1; a complete mutual group is 1.
     */
    public function density(): float
    {
        if ($this->size < 2) {
            return 0.0;
        }

        $possible = $this->size * ($this->size - 1);

        return round($this->edgeCount / $possible, 4);
    }
}
