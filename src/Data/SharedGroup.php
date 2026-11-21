<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * A connected group (component) in a `shared` graph.
 *
 * Groups are the connected components of the pruned pair list. The members and
 * edges are bounded lists: a large group still opens with an overview and a
 * capped sample instead of dumping every pair into the browser.
 */
final readonly class SharedGroup
{
    /**
     * @param  list<SharedNode>  $members
     * @param  list<SharedEdge>  $edges
     */
    public function __construct(
        public string $id,
        public int $size = 0,
        public int $edgeCount = 0,
        public int $totalWeight = 0,
        public int $maxWeight = 0,
        public array $members = [],
        public array $edges = [],
    ) {}

    /**
     * Share of all possible pairs that actually exist, between 0 and 1.
     */
    public function density(): float
    {
        if ($this->size < 2) {
            return 0.0;
        }

        $possible = $this->size * ($this->size - 1) / 2;

        return round($this->edgeCount / $possible, 4);
    }

    /**
     * Average number of shared things per pair.
     */
    public function averageWeight(): float
    {
        if ($this->edgeCount === 0) {
            return 0.0;
        }

        return round($this->totalWeight / $this->edgeCount, 2);
    }
}
