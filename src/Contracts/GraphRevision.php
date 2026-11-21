<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

/**
 * Revision markers for cache keys and ETags.
 *
 * Every graph keeps its own revision so rebuilding one graph does not throw
 * away payloads for another. `bump()` with no argument is the global escape
 * hatch used by importers that rewrite several tables at once.
 */
interface GraphRevision
{
    /**
     * Revision for one graph. The table list is part of the signature so a
     * source can point at more than one table.
     */
    public function forGraph(string $graph, string ...$tables): string;

    /**
     * Revision for a group of tables without naming a graph.
     */
    public function forTables(string ...$tables): string;

    /**
     * Invalidate revisions after a write. Passing a graph keeps the change
     * scoped; passing nothing invalidates every table-based revision.
     */
    public function bump(?string $graph = null): void;
}
