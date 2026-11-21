<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;

/**
 * Safe default for a graph whose source has not been bound yet.
 *
 * It returns an empty revision marker instead of failing, so a host app can
 * register a graph first and attach its source in a later deployment.
 */
final readonly class NullGraphSource implements GraphSource
{
    public function __construct(private GraphRevision $revisions) {}

    public function revision(GraphDefinition $graph): string
    {
        return $this->revisions->forGraph($graph->name);
    }

    public function rebuild(GraphDefinition $graph, bool $full = false): GraphRebuildResult
    {
        return new GraphRebuildResult(
            graph: $graph->name,
            revision: $this->revision($graph),
        );
    }
}
