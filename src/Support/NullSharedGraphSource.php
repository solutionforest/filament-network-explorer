<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use SolutionForest\FilamentNetworkExplorer\Contracts\SharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\SharedGroup;
use SolutionForest\FilamentNetworkExplorer\Data\SharedInsights;

/**
 * Safe default for a shared explorer with no configured graph.
 */
final readonly class NullSharedGraphSource implements SharedGraphSource
{
    public function groups(GraphScope $scope): array
    {
        return [];
    }

    public function group(string $groupId, GraphScope $scope): ?SharedGroup
    {
        return null;
    }

    public function insights(): SharedInsights
    {
        return new SharedInsights;
    }

    public function known(array $ids): array
    {
        return [];
    }
}
