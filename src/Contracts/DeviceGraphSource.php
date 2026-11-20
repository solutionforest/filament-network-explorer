<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use SolutionForest\FilamentNetworkExplorer\Data\DeviceCluster;
use SolutionForest\FilamentNetworkExplorer\Data\DeviceLink;
use SolutionForest\FilamentNetworkExplorer\Data\DeviceNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;

/**
 * Integration point for the device / account relationship map.
 *
 * Implementations may read an existing fraud schema directly or serve the
 * plugin's optional read-model tables. The plugin never assumes a specific
 * source schema.
 */
interface DeviceGraphSource
{
    /**
     * @return list<DeviceCluster>
     */
    public function clusters(GraphScope $scope): array;

    public function cluster(string $clusterId, GraphScope $scope): ?DeviceCluster;

    /**
     * @return list<DeviceNode>
     */
    public function devices(string $clusterId, GraphScope $scope): array;

    /**
     * @return list<string>
     */
    public function accounts(string $deviceId, GraphScope $scope): array;

    /**
     * @return list<DeviceLink>
     */
    public function links(string $clusterId, GraphScope $scope): array;

    /**
     * A stable revision used to key caches and ETags for this dataset.
     */
    public function revision(): string;
}
