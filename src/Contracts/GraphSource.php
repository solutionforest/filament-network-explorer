<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;

/**
 * Extension point that supplies the read model and rebuild behaviour for a
 * registered graph.
 *
 * The core never walks a graph per request: `rebuild()` prepares whatever the
 * source needs, and `revision()` returns a cheap cache key.
 */
interface GraphSource
{
    /**
     * A cheap revision marker for cache keys and ETags. It must change when the
     * underlying data changes.
     */
    public function revision(GraphDefinition $graph): string;

    /**
     * Recompute the source's read model. Implementations must be chunked and
     * resumable; the manager only serialises the result and bumps the cache.
     *
     * `$full` asks for a complete rebuild. Incremental sources may otherwise
     * recompute only the networks whose data changed since the previous run.
     */
    public function rebuild(GraphDefinition $graph, bool $full = false): GraphRebuildResult;
}
