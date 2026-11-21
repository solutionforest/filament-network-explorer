<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use SolutionForest\FilamentNetworkExplorer\Contracts\FollowGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\EgoNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\FollowCommunity;
use SolutionForest\FilamentNetworkExplorer\Data\FollowInsights;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;

/**
 * Answer used when no directed graph is registered for the following explorer.
 */
final class NullFollowGraphSource implements FollowGraphSource
{
    /**
     * @return list<FollowCommunity>
     */
    public function communities(GraphScope $scope): array
    {
        return [];
    }

    public function ego(string $nodeId, int $hops, GraphScope $scope): ?EgoNetwork
    {
        return null;
    }

    public function insights(): FollowInsights
    {
        return new FollowInsights;
    }
}
