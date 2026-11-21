<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\SharedGroup;
use SolutionForest\FilamentNetworkExplorer\Data\SharedInsights;

/**
 * Integration point for a `shared` graph: nodes linked by what they share,
 * weighted by how much they share.
 *
 * Devices linked by shared accounts and players linked by shared matches are
 * both served through this contract, so the explorer has one code path for
 * "linked by what they share".
 */
interface SharedGraphSource
{
    /**
     * The largest groups, highest size first, each with a bounded member sample.
     *
     * @return list<SharedGroup>
     */
    public function groups(GraphScope $scope): array;

    /**
     * One group with its bounded members and pair list, or null when the group
     * is not in the read model.
     */
    public function group(string $groupId, GraphScope $scope): ?SharedGroup;

    public function insights(): SharedInsights;

    /**
     * The subset of the given node ids that also exist in this graph, used to
     * compute overlap with another shared graph.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function known(array $ids): array;
}
