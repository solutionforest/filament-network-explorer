<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use SolutionForest\FilamentNetworkExplorer\Data\EntityCluster;
use SolutionForest\FilamentNetworkExplorer\Data\EntityLink;
use SolutionForest\FilamentNetworkExplorer\Data\EntityNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;

/**
 * Integration point for the entity / attribute relationship map.
 *
 * Implementations may read an existing fraud schema directly or serve the
 * plugin's optional read-model tables. The plugin never assumes a specific
 * source schema.
 */
interface EntityGraphSource
{
    /**
     * @return list<EntityCluster>
     */
    public function clusters(GraphScope $scope): array;

    public function cluster(string $clusterId, GraphScope $scope): ?EntityCluster;

    /**
     * @return list<EntityNode>
     */
    public function entities(string $clusterId, GraphScope $scope): array;

    /**
     * @return list<string>
     */
    public function attributes(string $entityId, GraphScope $scope): array;

    /**
     * @return list<EntityLink>
     */
    public function links(string $clusterId, GraphScope $scope): array;

    /**
     * A stable revision used to key caches and ETags for this dataset.
     */
    public function revision(): string;
}
