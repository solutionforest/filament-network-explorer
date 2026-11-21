<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook;

/**
 * Optional extension point for a source that can answer a single-node quick
 * look without the read model.
 *
 * Direct-source mode implements this so the quick-look dialog and the
 * related-graph action keep working without `network_graph_*` tables.
 */
interface GraphQuickLookSource
{
    /**
     * One node's nearest relationships and cheap counts, or null when the node
     * is not in the graph.
     */
    public function quickLook(string $node, int $limit): ?QuickLook;

    /**
     * The id an explorer page expects in `?focus=` for this node, or null when
     * the node has no focused view.
     */
    public function quickLookFocus(string $node): ?string;
}
