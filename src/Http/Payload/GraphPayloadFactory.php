<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Payload;

use SolutionForest\FilamentNetworkExplorer\Contracts\EntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\FollowGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphInsightSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\SharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\Coordinates;
use SolutionForest\FilamentNetworkExplorer\Data\EgoNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\EntityCluster;
use SolutionForest\FilamentNetworkExplorer\Data\EntityNode;
use SolutionForest\FilamentNetworkExplorer\Data\FollowCommunity;
use SolutionForest\FilamentNetworkExplorer\Data\FollowInsights;
use SolutionForest\FilamentNetworkExplorer\Data\FollowNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetworkSummary;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNode;
use SolutionForest\FilamentNetworkExplorer\Data\SearchResult;
use SolutionForest\FilamentNetworkExplorer\Data\SharedGroup;
use SolutionForest\FilamentNetworkExplorer\Data\SharedInsights;
use SolutionForest\FilamentNetworkExplorer\Data\SharedNode;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * Builds the JSON read models served to the browser.
 *
 * Edges reference nodes by integer index, node id strings are only emitted
 * once, and optional zero/empty fields are omitted to keep payloads small.
 * Identifiers become keyed HMAC display tokens, and routable entity ids become
 * encrypted handles, in client mode.
 */
final class GraphPayloadFactory
{
    /**
     * Insight entry keys that carry a raw entity id besides `id`.
     */
    private const PERSONAL_KEYS = ['root', 'root_id', 'node_id', 'entity_id', 'parent_id', 'referrer_id'];

    private const SEARCH_LIMIT = 25;

    public function __construct(
        private readonly EntityGraphSource $entities,
        private readonly GraphManager $graphs,
        private readonly GraphSearch $search,
        private readonly ClientIdCodec $codec,
        private readonly NetworkExplorerConfig $config,
    ) {}

    public function revision(): string
    {
        return md5(implode('|', [
            $this->entities->revision(),
            $this->referrals()->revision(),
            $this->followRevision(),
            $this->sharedRevision(),
            $this->search->revision(),
        ]));
    }

    /**
     * The revision used by the search payload (and its cache key).
     */
    public function searchRevision(): string
    {
        return $this->search->revision();
    }

    public function overview(GraphScope $scope, bool $redact, bool $includeEntities = true, bool $includeReferrals = true): GraphPayload
    {
        $clusters = [];
        $entityTotal = 0;
        $attributeTotal = 0;

        foreach ($includeEntities ? $this->entities->clusters($scope) : [] as $cluster) {
            $clusters[] = $this->entityClusterSummary($cluster, $redact);
            $entityTotal += $cluster->entityCount;
            $attributeTotal += $cluster->attributeCount;
        }

        $networks = [];
        $userTotal = 0;

        foreach ($includeReferrals ? $this->referrals()->networks($scope) : [] as $network) {
            $networks[] = $this->referralSummary($network, $redact);
            $userTotal += $network->size;
        }

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'entity_map' => [
                'clusters' => $clusters,
                'totals' => [
                    'clusters' => count($clusters),
                    'entities' => $entityTotal,
                    'attributes' => $attributeTotal,
                ],
            ],
            'referral' => [
                'networks' => $networks,
                'leaderboards' => $includeReferrals ? $this->leaderboards($redact) : ['direct' => [], 'downstream' => []],
                'totals' => [
                    'networks' => count($networks),
                    'users' => $userTotal,
                ],
            ],
        ];

        $insights = $includeReferrals ? $this->insights($redact) : null;

        if ($insights !== null) {
            $data['referral']['insights'] = $insights;
        }

        return $this->payload($data, $this->revisionOf($this->entities->revision(), $this->referrals()->revision()));
    }

    public function cluster(string $clusterId, GraphScope $scope, bool $redact): ?GraphPayload
    {
        $cluster = $this->entities->cluster($clusterId, $scope);

        if (! $cluster instanceof EntityCluster) {
            return null;
        }

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'cluster' => $this->entityCluster($cluster, $redact),
        ];

        return $this->payload($data, $this->entities->revision());
    }

    public function network(string $networkId, GraphScope $scope, bool $redact): ?GraphPayload
    {
        $network = $this->referrals()->network($networkId, $scope);

        if (! $network instanceof ReferralNetwork) {
            return null;
        }

        $indexes = [];
        $nodes = [];

        foreach ($network->nodes as $index => $node) {
            $indexes[$node->id] = $index;
            $nodes[] = $this->referralNode($node, $redact);
        }

        $edges = [];

        foreach ($network->edges as $edge) {
            $from = $indexes[$edge->referrerId] ?? null;
            $to = $indexes[$edge->inviteeId] ?? null;

            if ($from === null || $to === null) {
                continue;
            }

            $edges[] = [$from, $to];
        }

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'summary' => $this->referralSummary($network->summary, $redact),
            'nodes' => $nodes,
            'edges' => $edges,
        ];

        return $this->payload($data, $this->referrals()->revision());
    }

    public function entityAttributes(string $entityId, bool $redact): ?GraphPayload
    {
        $entity = $this->search->entity($entityId);

        if (! $entity instanceof EntityNode) {
            return null;
        }

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'entity' => $this->entityNode($entity, $redact),
            'attributes' => $this->redactList($entity->attributes, $redact),
        ];

        return $this->payload($data, $this->entities->revision());
    }

    public function search(string $query, bool $redact, bool $includeEntities = true, bool $includeReferrals = true): GraphPayload
    {
        $restricted = ! $includeEntities || ! $includeReferrals;
        // Over-fetch when a type is filtered out, so it cannot crowd out the rest.
        $results = $this->search->search($query, $restricted ? 100 : self::SEARCH_LIMIT, ! $redact);
        $items = [];

        foreach ($results as $result) {
            $visible = match ($result->type) {
                'entity' => $includeEntities,
                'network', 'user' => $includeReferrals,
                default => true,
            };

            if ($visible && count($items) < self::SEARCH_LIMIT) {
                $items[] = $this->searchResult($result, $redact);
            }
        }

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'query' => $query,
            'results' => $items,
        ];

        return $this->payload($data, $this->search->revision());
    }

    public function followOverview(GraphScope $scope, bool $redact): GraphPayload
    {
        $source = $this->follow();
        $communities = [];
        $memberTotal = 0;

        foreach ($source->communities($scope) as $community) {
            $communities[] = $this->followCommunity($community, $redact);
            $memberTotal += $community->size;
        }

        $insights = $source->insights();

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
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

        return $this->payload($data, $this->registeredRevision($this->config->followGraph()));
    }

    public function followEgo(string $person, int $hops, GraphScope $scope, bool $redact): ?GraphPayload
    {
        $ego = $this->follow()->ego($person, $hops, $scope);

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
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'ego' => [
                'root' => $this->followId($ego->rootId, $redact),
                'hops' => $ego->hops,
                'nodes' => $nodes,
                'edges' => $edges,
                'truncated' => $ego->truncated,
                'omitted_nodes' => $ego->omittedNodes,
                'omitted_edges' => $ego->omittedEdges,
            ],
        ];

        return $this->payload($data, $this->registeredRevision($this->config->followGraph()));
    }

    public function sharedOverview(GraphScope $scope, bool $redact): GraphPayload
    {
        $source = $this->shared();
        $groups = [];

        foreach ($source->groups($scope) as $group) {
            $groups[] = $this->sharedGroupSummary($group, $redact);
        }

        $insights = $source->insights();

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'shared' => [
                'graph' => $this->config->sharedGraph(),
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

        return $this->payload($data, $this->registeredRevision($this->config->sharedGraph()));
    }

    public function sharedGroup(string $groupId, GraphScope $scope, bool $redact): ?GraphPayload
    {
        $group = $this->shared()->group($groupId, $scope);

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
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'group' => [
                'id' => $redact ? $this->codec->handle($group->id) : $group->id,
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

        return $this->payload($data, $this->registeredRevision($this->config->sharedGraph()));
    }

    private function revisionOf(string ...$parts): string
    {
        return md5(implode('|', $parts));
    }

    /**
     * The revision of a named graph, or a stable placeholder when the host has
     * not registered it (the null sources then serve an empty payload).
     */
    private function registeredRevision(string $graph): string
    {
        return $this->graphs->has($graph)
            ? $this->graphs->revision($graph)
            : $this->revisionOf('unregistered', $graph);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function payload(array $data, string $revision): GraphPayload
    {
        $encoded = json_encode($data, JSON_THROW_ON_ERROR);

        return new GraphPayload(
            revision: $revision,
            etag: md5($encoded),
            data: $data,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function entityClusterSummary(EntityCluster $cluster, bool $redact): array
    {
        $data = [
            'id' => $redact ? $this->codec->handle($cluster->id) : $cluster->id,
            'rank' => $cluster->rank,
            'entity_count' => $cluster->entityCount,
            'attribute_count' => $cluster->attributeCount,
            'shared_attribute_count' => $cluster->sharedAttributeCount,
            'duplicate_name_count' => $cluster->duplicateNameCount,
            'severity' => $cluster->severity,
        ];

        if ($cluster->center instanceof Coordinates) {
            $data['center'] = [$cluster->center->x, $cluster->center->y, $cluster->center->z];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function entityCluster(EntityCluster $cluster, bool $redact): array
    {
        $indexes = [];
        $entities = [];

        foreach ($cluster->entities as $index => $entity) {
            $indexes[$entity->id] = $index;
            $entities[] = $this->entityNode($entity, $redact);
        }

        $edges = [];

        foreach ($cluster->links as $link) {
            $from = $indexes[$link->entityA] ?? null;
            $to = $indexes[$link->entityB] ?? null;

            if ($from === null || $to === null) {
                continue;
            }

            $edges[] = [$from, $to, $link->weight];
        }

        $data = [
            'id' => $redact ? $this->codec->handle($cluster->id) : $cluster->id,
            'rank' => $cluster->rank,
            'entity_count' => $cluster->entityCount,
            'attribute_count' => $cluster->attributeCount,
            'shared_attribute_count' => $cluster->sharedAttributeCount,
            'duplicate_name_count' => $cluster->duplicateNameCount,
            'severity' => $cluster->severity,
            'entities' => $entities,
            'edges' => $edges,
        ];

        if ($cluster->center instanceof Coordinates) {
            $data['center'] = [$cluster->center->x, $cluster->center->y, $cluster->center->z];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function entityNode(EntityNode $entity, bool $redact): array
    {
        $data = [
            'id' => $redact ? $this->codec->handle($entity->id) : $entity->id,
            'model' => $entity->model,
            'os' => $entity->os,
            'attribute_count' => $entity->attributeCount,
        ];

        if (! $redact && $entity->fingerprint !== '') {
            $data['fingerprint'] = $entity->fingerprint;
        }

        if ($entity->position instanceof Coordinates) {
            $data['pos'] = [$entity->position->x, $entity->position->y, $entity->position->z];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function referralNode(ReferralNode $node, bool $redact): array
    {
        $data = [
            'id' => $this->redactId($node->id, $redact),
        ];

        if ($node->depth !== null) {
            $data['depth'] = $node->depth;
        }

        if ($node->directReferrals > 0) {
            $data['dir'] = $node->directReferrals;
        }

        if ($node->downstreamReach > 0) {
            $data['tot'] = $node->downstreamReach;
        }

        if ($node->onSharedEntity) {
            $data['ent'] = true;
        }

        if ($node->selfReferral) {
            $data['self'] = true;
        }

        if ($node->inCycle) {
            $data['cycle'] = true;
        }

        if ($node->position instanceof Coordinates) {
            $data['pos'] = [$node->position->x, $node->position->y, $node->position->z];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function referralSummary(ReferralNetworkSummary $network, bool $redact): array
    {
        $data = [
            // Client mode always ships a reversible handle, never the raw id:
            // a model-bound network id is a root user id, so it must not leak.
            // The controller resolves the handle for the detail fetch.
            'id' => $redact ? $this->codec->handle($network->id) : $network->id,
            'size' => $network->size,
            'roots' => $this->redactList($network->rootIds, $redact),
        ];

        if ($network->maxDepth > 0) {
            $data['max_depth'] = $network->maxDepth;
        }

        if ($network->maxDirectReferrals > 0) {
            $data['max_dir'] = $network->maxDirectReferrals;
        }

        if ($network->maxDownstreamReach > 0) {
            $data['max_tot'] = $network->maxDownstreamReach;
        }

        if ($network->selfReferralCount > 0) {
            $data['self_ref'] = $network->selfReferralCount;
        }

        if ($network->cycleCount > 0) {
            $data['cycle'] = $network->cycleCount;
        }

        if ($network->onEntityCount > 0) {
            $data['on_entity'] = $network->onEntityCount;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function searchResult(SearchResult $result, bool $redact): array
    {
        $id = match (true) {
            ! $redact => $result->id,
            // Entity results must be fetchable by the client detail endpoint.
            $result->type === 'entity' => $this->codec->handle($result->id),
            // Network ids are movable through the same opaque handle as a
            // network summary, so a client can still open a search hit.
            $result->type === 'network' => $this->codec->handle($result->id),
            default => $this->redactId($result->id, true),
        };

        $data = [
            'type' => $result->type,
            'id' => $id,
            'label' => $redact ? ucfirst($result->type) : $result->label,
        ];

        if ($result->contextId !== null && $result->contextId !== '') {
            $data['context'] = $this->redactId($result->contextId, $redact);
        }

        return $data;
    }

    /**
     * @return array{direct: list<array{id: string, count: int}>, downstream: list<array{id: string, count: int}>}
     */
    private function leaderboards(bool $redact): array
    {
        $leaderboards = $this->referrals()->leaderboards(15);

        if (! $redact) {
            return $leaderboards;
        }

        $redacted = [
            'direct' => [],
            'downstream' => [],
        ];

        foreach ($leaderboards as $metric => $entries) {
            foreach ($entries as $entry) {
                $redacted[$metric][] = [
                    'id' => $this->redactId($entry['id'], true),
                    'count' => $entry['count'],
                ];
            }
        }

        return $redacted;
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
            'id' => $this->followDisplayId($community->id, $redact),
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
            'id' => $this->followId($node->id, $redact),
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
            $data['comm'] = $this->followDisplayId($node->communityId, $redact);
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
                'id' => $this->followId($entry['id'], $redact),
                'count' => $entry['count'],
            ];
        }

        $fastestGrowing = [];

        foreach ($insights->fastestGrowing as $entry) {
            $fastestGrowing[] = [
                'id' => $this->followId($entry['id'], $redact),
                'gained' => $entry['gained'],
            ];
        }

        $spamLike = [];

        foreach ($insights->spamLike as $entry) {
            $spamLike[] = [
                'id' => $this->followId($entry['id'], $redact),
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
                $members[] = $this->followId($member, $redact);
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

    /**
     * A routable identifier: an encrypted handle in client mode.
     */
    private function followId(string $id, bool $redact): string
    {
        return $redact ? $this->codec->handle($id) : $id;
    }

    /**
     * A display-only identifier: a keyed HMAC in client mode.
     */
    private function followDisplayId(string $id, bool $redact): string
    {
        return $redact ? $this->codec->redact($id) : $id;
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
            'id' => $redact ? $this->codec->handle($group->id) : $group->id,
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
            'id' => $this->sharedDisplayId($node->id, $redact),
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
                $members[] = $this->sharedDisplayId($member, $redact);
            }

            $squads[] = [
                'id' => $this->sharedGroupDisplayId($squad['id'], $redact),
                'size' => $squad['size'],
                'density' => $squad['density'],
                'average_weight' => $squad['average_weight'],
                'members' => $members,
            ];
        }

        $pairs = [];

        foreach ($insights->suspiciousPairs as $pair) {
            $pairs[] = [
                'a' => $this->sharedDisplayId($pair['a'], $redact),
                'b' => $this->sharedDisplayId($pair['b'], $redact),
                'weight' => $pair['weight'],
                'partners_a' => $pair['partners_a'],
                'partners_b' => $pair['partners_b'],
            ];
        }

        $solo = [];

        foreach ($insights->soloAccounts as $account) {
            $solo[] = [
                'id' => $this->sharedDisplayId($account['id'], $redact),
                'partner' => $this->sharedDisplayId($account['partner'], $redact),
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
                $sample[] = $this->sharedDisplayId($id, $redact);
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

    private function sharedRevision(): string
    {
        $name = $this->config->sharedGraph();

        return $this->graphs->has($name) ? $this->graphs->revision($name) : 'none';
    }

    private function shared(): SharedGraphSource
    {
        return $this->graphs->sharedSource();
    }

    /**
     * A routable group identifier: an encrypted handle in client mode.
     */
    private function sharedGroupDisplayId(string $id, bool $redact): string
    {
        return $redact ? $this->codec->handle($id) : $id;
    }

    /**
     * A display-only person identifier: a keyed HMAC in client mode.
     */
    private function sharedDisplayId(string $id, bool $redact): string
    {
        return $redact ? $this->codec->redact($id) : $id;
    }

    private function followRevision(): string
    {
        $name = $this->config->followGraph();

        return $this->graphs->has($name) ? $this->graphs->revision($name) : 'none';
    }

    private function follow(): FollowGraphSource
    {
        return $this->graphs->followSource();
    }

    private function redactId(string $id, bool $redact): string
    {
        return $redact ? $this->codec->redact($id) : $id;
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function redactList(array $ids, bool $redact): array
    {
        $result = [];

        foreach ($ids as $id) {
            $result[] = $this->redactId($id, $redact);
        }

        return $result;
    }

    private function referrals(): ReferralGraphSource
    {
        return $this->graphs->referralSource();
    }

    /**
     * Cached referral insights, with personal ids redacted in client mode.
     *
     * @return array<string, mixed>|null
     */
    private function insights(bool $redact): ?array
    {
        $source = $this->referrals();

        if (! $source instanceof GraphInsightSource) {
            return null;
        }

        $data = $source->insights()->toArray();

        if (! $redact) {
            return $data;
        }

        $data['top_referrers'] = $this->redactEntries($data['top_referrers'] ?? []);
        $data['bursts'] = $this->redactEntries($data['bursts'] ?? []);
        $data['biggest_networks'] = $this->handleEntries($data['biggest_networks'] ?? []);

        return $data;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function handleEntries(mixed $entries): array
    {
        if (! is_array($entries)) {
            return [];
        }

        $handled = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $data = [];

            foreach ($entry as $key => $value) {
                $data[(string) $key] = match (true) {
                    $key === 'id' && is_string($value) => $this->codec->handle($value),
                    in_array($key, self::PERSONAL_KEYS, true) => is_scalar($value) ? $this->redactId((string) $value, true) : null,
                    default => $value,
                };
            }

            $handled[] = $data;
        }

        return $handled;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function redactEntries(mixed $entries): array
    {
        if (! is_array($entries)) {
            return [];
        }

        $redacted = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $data = [];

            foreach ($entry as $key => $value) {
                $data[(string) $key] = ($key === 'id' || in_array($key, self::PERSONAL_KEYS, true)) && is_scalar($value)
                    ? $this->redactId((string) $value, true)
                    : $value;
            }

            $redacted[] = $data;
        }

        return $redacted;
    }
}
