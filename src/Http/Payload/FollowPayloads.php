<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Payload;

use SolutionForest\FilamentNetworkExplorer\Contracts\FollowGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\EgoNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\FollowCommunity;
use SolutionForest\FilamentNetworkExplorer\Data\FollowInsights;
use SolutionForest\FilamentNetworkExplorer\Data\FollowNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;

/**
 * JSON for the following explorer.
 */
final readonly class FollowPayloads extends Payloads
{
    public function revision(): string
    {
        $name = $this->config->followGraph();

        return $this->graphs->has($name) ? $this->graphs->revision($name) : 'none';
    }

    public function followOverview(GraphScope $scope, bool $redact, ?string $graph = null): GraphPayload
    {
        $source = $this->follow($graph);
        $communities = [];
        $memberTotal = 0;

        foreach ($source->communities($scope) as $community) {
            $communities[] = $this->followCommunity($community, $redact);
            $memberTotal += $community->size;
        }

        $insights = $source->insights();

        $data = [
            'follow' => [
                'communities' => $communities,
                'insights' => $this->followInsights($insights, $redact),
                'totals' => [
                    'communities' => $insights->totalCommunities > 0 ? $insights->totalCommunities : count($communities),
                    'people' => $insights->totalNodes > 0 ? $insights->totalNodes : $memberTotal,
                    'follows' => $insights->totalEdges,
                    'mutual_follows' => $insights->mutualEdges,
                    'mutual_rate' => $insights->mutualRate(),
                ],
            ],
        ];

        return $this->payload($data, $redact, $this->registeredRevision($graph ?? $this->config->followGraph()));
    }

    public function followEgo(string $person, int $hops, GraphScope $scope, bool $redact, ?string $graph = null): ?GraphPayload
    {
        $ego = $this->follow($graph)->ego($person, $hops, $scope);

        if (! $ego instanceof EgoNetwork) {
            return null;
        }

        $indexes = [];
        $nodes = [];

        foreach ($ego->nodes as $index => $node) {
            $indexes[$node->id] = $index;
            $nodes[] = $this->followNode($node, $redact);
        }

        $edges = [];

        foreach ($ego->edges as $edge) {
            $from = $indexes[$edge->fromId] ?? null;
            $to = $indexes[$edge->toId] ?? null;

            if ($from === null || $to === null) {
                continue;
            }

            $edges[] = [$from, $to, $edge->mutual ? 1 : 0];
        }

        $data = [
            'ego' => [
                'root' => $this->routableId($ego->rootId, $redact),
                'hops' => $ego->hops,
                'nodes' => $nodes,
                'edges' => $edges,
                'truncated' => $ego->truncated,
                'omitted_nodes' => $ego->omittedNodes,
                'omitted_edges' => $ego->omittedEdges,
            ],
        ];

        return $this->payload($data, $redact, $this->registeredRevision($graph ?? $this->config->followGraph()));
    }

    /**
     * @return array<string, mixed>
     */
    private function followCommunity(FollowCommunity $community, bool $redact): array
    {
        $members = [];

        foreach ($community->members as $member) {
            $members[] = $this->followNode($member, $redact);
        }

        return [
            'id' => $this->displayId($community->id, $redact),
            'size' => $community->size,
            'edges' => $community->edgeCount,
            'mutual' => $community->mutualEdgeCount,
            'density' => $community->density(),
            'members' => $members,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function followNode(FollowNode $node, bool $redact): array
    {
        $data = [
            'id' => $this->routableId($node->id, $redact),
        ];

        if ($node->hop !== null) {
            $data['hop'] = $node->hop;
        }

        if ($node->inDegree > 0) {
            $data['in'] = $node->inDegree;
        }

        if ($node->outDegree > 0) {
            $data['out'] = $node->outDegree;
        }

        if ($node->mutualCount > 0) {
            $data['mut'] = $node->mutualCount;
        }

        if ($node->communityId !== null) {
            $data['comm'] = $this->displayId($node->communityId, $redact);
        }

        if ($node->moreIn > 0) {
            $data['more_in'] = $node->moreIn;
        }

        if ($node->moreOut > 0) {
            $data['more_out'] = $node->moreOut;
        }

        $data['fb'] = $node->followBackRate();

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function followInsights(FollowInsights $insights, bool $redact): array
    {
        $mostFollowed = [];

        foreach ($insights->mostFollowed as $entry) {
            $mostFollowed[] = [
                'id' => $this->routableId($entry['id'], $redact),
                'count' => $entry['count'],
            ];
        }

        $fastestGrowing = [];

        foreach ($insights->fastestGrowing as $entry) {
            $fastestGrowing[] = [
                'id' => $this->routableId($entry['id'], $redact),
                'gained' => $entry['gained'],
            ];
        }

        $spamLike = [];

        foreach ($insights->spamLike as $entry) {
            $spamLike[] = [
                'id' => $this->routableId($entry['id'], $redact),
                'following' => $entry['following'],
                'mutual' => $entry['mutual'],
                'non_mutual' => $entry['non_mutual'],
                'follow_back_rate' => $entry['follow_back_rate'],
            ];
        }

        $rings = [];

        foreach ($insights->followRings as $ring) {
            $members = [];

            foreach ($ring['members'] as $member) {
                $members[] = $this->routableId($member, $redact);
            }

            $rings[] = ['size' => $ring['size'], 'members' => $members];
        }

        return [
            'most_followed' => $mostFollowed,
            'fastest_growing' => $fastestGrowing,
            'spam_like' => $spamLike,
            'follow_rings' => $rings,
            'growth_window_days' => $insights->growthWindowDays,
            'totals' => [
                'nodes' => $insights->totalNodes,
                'edges' => $insights->totalEdges,
                'mutual_edges' => $insights->mutualEdges,
                'mutual_rate' => $insights->mutualRate(),
                'communities' => $insights->totalCommunities,
            ],
            'computed_at' => $insights->computedAt,
        ];
    }

    private function follow(?string $graph = null): FollowGraphSource
    {
        return $this->graphs->followSource($graph);
    }
}
