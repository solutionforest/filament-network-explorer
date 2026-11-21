<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use SolutionForest\FilamentNetworkExplorer\Data\EgoNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\FollowCommunity;
use SolutionForest\FilamentNetworkExplorer\Data\FollowInsights;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;

/**
 * Integration point for the following explorer.
 *
 * Implementations read the read model written by their rebuild. A request may
 * read aggregates and a bounded ego network; it must never load the whole
 * directed graph.
 */
interface FollowGraphSource
{
    /**
     * The largest connected groups, highest size first.
     *
     * @return list<FollowCommunity>
     */
    public function communities(GraphScope $scope): array;

    /**
     * A bounded k-hop neighbourhood around one person, or null when the person
     * is not in the read model.
     */
    public function ego(string $nodeId, int $hops, GraphScope $scope): ?EgoNetwork;

    public function insights(): FollowInsights;
}
