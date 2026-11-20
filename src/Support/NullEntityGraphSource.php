<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use SolutionForest\FilamentNetworkExplorer\Contracts\EntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\EntityCluster;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;

/**
 * Safe default binding so the plugin boots before an application supplies its
 * own source implementation.
 */
final class NullEntityGraphSource implements EntityGraphSource
{
    public function clusters(GraphScope $scope): array
    {
        return [];
    }

    public function cluster(string $clusterId, GraphScope $scope): ?EntityCluster
    {
        return null;
    }

    public function entities(string $clusterId, GraphScope $scope): array
    {
        return [];
    }

    public function attributes(string $entityId, GraphScope $scope): array
    {
        return [];
    }

    public function links(string $clusterId, GraphScope $scope): array
    {
        return [];
    }

    public function revision(): string
    {
        return 'empty';
    }
}
