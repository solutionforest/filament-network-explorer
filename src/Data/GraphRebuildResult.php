<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * Outcome of one graph rebuild.
 */
final readonly class GraphRebuildResult
{
    public function __construct(
        public string $graph,
        public string $revision,
        public int $nodes = 0,
        public int $edges = 0,
        public float $durationMs = 0.0,
    ) {}

    public function with(?string $revision = null, ?float $durationMs = null): self
    {
        return new self(
            graph: $this->graph,
            revision: $revision ?? $this->revision,
            nodes: $this->nodes,
            edges: $this->edges,
            durationMs: $durationMs ?? $this->durationMs,
        );
    }
}
