<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralEdge;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetworkSummary;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNode;

/**
 * Integration point for the referral network explorer.
 *
 * Referral graphs are usually deeper and larger than device clusters, so
 * implementations are expected to persist depth / downstream reach in a
 * closure table or an equivalent read model rather than walking the graph per
 * request.
 */
interface ReferralGraphSource
{
    /**
     * @return list<ReferralNetworkSummary>
     */
    public function networks(GraphScope $scope): array;

    public function network(string $networkId, GraphScope $scope): ?ReferralNetwork;

    /**
     * @return list<ReferralNode>
     */
    public function nodes(string $networkId, GraphScope $scope): array;

    /**
     * @return list<ReferralEdge>
     */
    public function edges(string $networkId, GraphScope $scope): array;

    /**
     * Direct and downstream leaderboards, ordered by count descending.
     *
     * @return array{direct: list<array{id: string, count: int}>, downstream: list<array{id: string, count: int}>}
     */
    public function leaderboards(int $limit): array;

    /**
     * A stable revision used to key caches and ETags for this dataset.
     */
    public function revision(): string;
}
