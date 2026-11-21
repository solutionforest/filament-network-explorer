<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * An undirected, weighted pair in a `shared` graph.
 *
 * The pair is stored once with `a < b`; the weight is how many things the two
 * nodes share.
 */
final readonly class SharedEdge
{
    public function __construct(
        public string $a,
        public string $b,
        public int $weight,
    ) {}
}
