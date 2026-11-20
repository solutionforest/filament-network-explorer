<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use SolutionForest\FilamentNetworkExplorer\Contracts\DeviceGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\DeviceCluster;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;

/**
 * Safe default binding so the plugin boots before an application supplies its
 * own source implementation.
 */
final class NullDeviceGraphSource implements DeviceGraphSource
{
    public function clusters(GraphScope $scope): array
    {
        return [];
    }

    public function cluster(string $clusterId, GraphScope $scope): ?DeviceCluster
    {
        return null;
    }

    public function devices(string $clusterId, GraphScope $scope): array
    {
        return [];
    }

    public function accounts(string $deviceId, GraphScope $scope): array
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
