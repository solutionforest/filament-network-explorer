<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after a graph has been rebuilt and its revision bumped.
 */
final readonly class GraphRebuilt
{
    use Dispatchable;

    public function __construct(
        public string $graph,
        public string $kind,
        public string $revision,
        public int $nodes = 0,
        public int $edges = 0,
        public float $durationMs = 0.0,
    ) {}
}
