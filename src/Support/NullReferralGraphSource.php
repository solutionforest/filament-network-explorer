<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetwork;

/**
 * Safe default binding so the plugin boots before an application supplies its
 * own source implementation.
 */
final class NullReferralGraphSource implements ReferralGraphSource
{
    public function networks(GraphScope $scope): array
    {
        return [];
    }

    public function network(string $networkId, GraphScope $scope): ?ReferralNetwork
    {
        return null;
    }

    public function nodes(string $networkId, GraphScope $scope): array
    {
        return [];
    }

    public function edges(string $networkId, GraphScope $scope): array
    {
        return [];
    }

    public function leaderboards(int $limit): array
    {
        return [
            'direct' => [],
            'downstream' => [],
        ];
    }

    public function revision(): string
    {
        return 'empty';
    }
}
