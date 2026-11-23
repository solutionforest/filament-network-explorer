<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Payload;

use SolutionForest\FilamentNetworkExplorer\Contracts\SharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\SharedGroup;
use SolutionForest\FilamentNetworkExplorer\Data\SharedInsights;
use SolutionForest\FilamentNetworkExplorer\Data\SharedNode;

/**
 * JSON for the shared (co-play) explorer.
 */
final readonly class SharedPayloads extends Payloads
{
    public function revision(): string
    {
        $name = $this->config->sharedGraph();

        return $this->graphs->has($name) ? $this->graphs->revision($name) : 'none';
    }

    public function sharedOverview(GraphScope $scope, bool $redact, ?string $graph = null): GraphPayload
    {
        $name = $graph ?? $this->config->sharedGraph();
        $source = $this->shared($graph);
        $groups = [];

        foreach ($source->groups($scope) as $group) {
            $groups[] = $this->sharedGroupSummary($group, $redact);
        }

        $insights = $source->insights();

        $data = [
            'shared' => [
                'graph' => $name,
                'groups' => $groups,
                'insights' => $this->sharedInsights($insights, $redact),
                'totals' => [
                    'nodes' => $insights->totalNodes,
                    'pairs' => $insights->totalPairs,
                    'groups' => $insights->totalGroups > 0 ? $insights->totalGroups : count($groups),
                    'min_shared' => $insights->minShared,
                    'window_days' => $insights->windowDays,
                ],
            ],
        ];

        return $this->payload($data, $redact, $this->registeredRevision($name));
    }

    public function sharedGroup(string $groupId, GraphScope $scope, bool $redact, ?string $graph = null): ?GraphPayload
    {
        $name = $graph ?? $this->config->sharedGraph();
        $group = $this->shared($graph)->group($groupId, $scope);

        if (! $group instanceof SharedGroup) {
            return null;
        }

        $indexes = [];
        $nodes = [];

        foreach ($group->members as $index => $node) {
            $indexes[$node->id] = $index;
            $nodes[] = $this->sharedNode($node, $redact);
        }

        $edges = [];

        foreach ($group->edges as $edge) {
            $from = $indexes[$edge->a] ?? null;
            $to = $indexes[$edge->b] ?? null;

            if ($from === null || $to === null) {
                continue;
            }

            $edges[] = [$from, $to, $edge->weight];
        }

        $data = [
            'group' => [
                'id' => $this->routableId($group->id, $redact),
                'size' => $group->size,
                'edge_count' => $group->edgeCount,
                'density' => $group->density(),
                'average_weight' => $group->averageWeight(),
                'total_weight' => $group->totalWeight,
                'max_weight' => $group->maxWeight,
                'truncated' => count($nodes) < $group->size || count($edges) < $group->edgeCount,
                'omitted_nodes' => max(0, $group->size - count($nodes)),
                'omitted_edges' => max(0, $group->edgeCount - count($edges)),
                'nodes' => $nodes,
                'edges' => $edges,
            ],
        ];

        return $this->payload($data, $redact, $this->registeredRevision($name));
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedGroupSummary(SharedGroup $group, bool $redact): array
    {
        $members = [];

        foreach ($group->members as $member) {
            $members[] = $this->sharedNode($member, $redact);
        }

        $data = [
            'id' => $this->routableId($group->id, $redact),
            'size' => $group->size,
            'edges' => $group->edgeCount,
            'density' => $group->density(),
            'average_weight' => $group->averageWeight(),
            'total_weight' => $group->totalWeight,
            'max_weight' => $group->maxWeight,
            'members' => $members,
        ];

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedNode(SharedNode $node, bool $redact): array
    {
        $data = [
            'id' => $this->displayId($node->id, $redact),
        ];

        if ($node->sharedCount > 0) {
            $data['shared'] = $node->sharedCount;
        }

        if ($node->partnerCount > 0) {
            $data['partners'] = $node->partnerCount;
        }

        if ($node->repeatPartnerCount > 0) {
            $data['repeats'] = $node->repeatPartnerCount;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedInsights(SharedInsights $insights, bool $redact): array
    {
        $squads = [];

        foreach ($insights->regularSquads as $squad) {
            $members = [];

            foreach ($squad['members'] as $member) {
                $members[] = $this->displayId($member, $redact);
            }

            $squads[] = [
                'id' => $this->routableId($squad['id'], $redact),
                'size' => $squad['size'],
                'density' => $squad['density'],
                'average_weight' => $squad['average_weight'],
                'members' => $members,
            ];
        }

        $pairs = [];

        foreach ($insights->suspiciousPairs as $pair) {
            $pairs[] = [
                'a' => $this->displayId($pair['a'], $redact),
                'b' => $this->displayId($pair['b'], $redact),
                'weight' => $pair['weight'],
                'partners_a' => $pair['partners_a'],
                'partners_b' => $pair['partners_b'],
            ];
        }

        $solo = [];

        foreach ($insights->soloAccounts as $account) {
            $solo[] = [
                'id' => $this->displayId($account['id'], $redact),
                'partner' => $this->displayId($account['partner'], $redact),
                'shared' => $account['shared'],
            ];
        }

        $data = [
            'regular_squads' => $squads,
            'suspicious_pairs' => $pairs,
            'solo_accounts' => $solo,
            'totals' => [
                'nodes' => $insights->totalNodes,
                'pairs' => $insights->totalPairs,
                'groups' => $insights->totalGroups,
                'min_shared' => $insights->minShared,
                'window_days' => $insights->windowDays,
            ],
            'computed_at' => $insights->computedAt,
        ];

        if ($insights->deviceOverlap !== null) {
            $sample = [];

            foreach ($insights->deviceOverlap['sample'] as $id) {
                $sample[] = $this->displayId($id, $redact);
            }

            $data['device_overlap'] = [
                'count' => $insights->deviceOverlap['count'],
                'rate' => $insights->deviceOverlap['rate'],
                'sample' => $sample,
            ];
        }

        if ($insights->overlapGraph !== null) {
            $data['overlap_graph'] = $insights->overlapGraph;
        }

        return $data;
    }

    private function shared(?string $graph = null): SharedGraphSource
    {
        return $this->graphs->sharedSource($graph);
    }
}
