<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * Adapter that keeps the existing entity map and referral explorer on the
 * public graph API.
 *
 * The read-model tables are materialised by an importer, so rebuilding this
 * source only refreshes the revision marker; the importer owns the table writes.
 */
final readonly class ReadModelGraphSource implements GraphSource
{
    public function __construct(
        private NetworkExplorerConfig $config,
        private GraphRevision $revisions,
    ) {}

    public function revision(GraphDefinition $graph): string
    {
        $tables = $this->config->tables();

        return $graph->stringOption('read_model') === 'referral'
            ? $this->revisions->forGraph(
                $graph->name,
                $tables->referralStats,
                $tables->referralClosure,
                $tables->entityLinks,
                $tables->entityAttributeLinks,
            )
            : $this->revisions->forGraph(
                $graph->name,
                $tables->entityClusters,
                $tables->entityClusterMembers,
                $tables->entityLinks,
            );
    }

    public function rebuild(GraphDefinition $graph, bool $full = false): GraphRebuildResult
    {
        return new GraphRebuildResult(
            graph: $graph->name,
            revision: $this->revision($graph),
        );
    }
}
