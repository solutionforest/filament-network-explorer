<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Payload;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use SolutionForest\FilamentNetworkExplorer\Contracts\EntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\Coordinates;
use SolutionForest\FilamentNetworkExplorer\Data\EntityCluster;
use SolutionForest\FilamentNetworkExplorer\Data\EntityNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetworkSummary;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNode;
use SolutionForest\FilamentNetworkExplorer\Data\SearchResult;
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
    public function __construct(
        private readonly EntityGraphSource $entities,
        private readonly ReferralGraphSource $referrals,
        private readonly GraphSearch $search,
        private readonly NetworkExplorerConfig $config,
        private readonly ClientIdCodec $codec,
    ) {}

    public function revision(): string
    {
        return md5(implode('|', [
            $this->entities->revision(),
            $this->referrals->revision(),
            $this->search->revision(),
        ]));
    }

    public function overview(bool $redact): GraphPayload
    {
        $scope = $this->scope();
        $clusters = [];
        $entityTotal = 0;
        $attributeTotal = 0;

        foreach ($this->entities->clusters($scope) as $cluster) {
            $clusters[] = $this->entityClusterSummary($cluster, $redact);
            $entityTotal += $cluster->entityCount;
            $attributeTotal += $cluster->attributeCount;
        }

        $networks = [];
        $userTotal = 0;

        foreach ($this->referrals->networks($scope) as $network) {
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
                'leaderboards' => $this->leaderboards($redact),
                'totals' => [
                    'networks' => count($networks),
                    'users' => $userTotal,
                ],
            ],
        ];

        return $this->payload($data);
    }

    public function cluster(string $clusterId, bool $redact): ?GraphPayload
    {
        $cluster = $this->entities->cluster($clusterId, $this->scope());

        if (! $cluster instanceof EntityCluster) {
            return null;
        }

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'cluster' => $this->entityCluster($cluster, $redact),
        ];

        return $this->payload($data);
    }

    public function network(string $networkId, bool $redact): ?GraphPayload
    {
        $network = $this->referrals->network($networkId, $this->scope());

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

        return $this->payload($data);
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

        return $this->payload($data);
    }

    public function search(string $query, bool $redact): GraphPayload
    {
        $results = $this->search->search($query, 25, ! $redact);
        $items = [];

        foreach ($results as $result) {
            $items[] = $this->searchResult($result, $redact);
        }

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'query' => $query,
            'results' => $items,
        ];

        return $this->payload($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function payload(array $data): GraphPayload
    {
        $encoded = json_encode($data, JSON_THROW_ON_ERROR);

        return new GraphPayload(
            revision: $this->revision(),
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
            // Network ids are aggregate grouping keys, not personal data; the
            // client explorer needs them to fetch a network by id. User roots
            // and node ids remain redacted.
            'id' => $network->id,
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
            // Network ids are aggregate keys used for fetching; keep them raw.
            $result->type === 'network' => $result->id,
            default => $this->redactId($result->id, true),
        };

        $data = [
            'type' => $result->type,
            'id' => $id,
            'label' => $redact ? ucfirst($result->type) : $result->label,
        ];

        if ($result->contextId !== null && $result->contextId !== '') {
            $data['context'] = $redact && $result->type !== 'network'
                ? $this->redactId($result->contextId, true)
                : $result->contextId;
        }

        return $data;
    }

    /**
     * @return array{direct: list<array{id: string, count: int}>, downstream: list<array{id: string, count: int}>}
     */
    private function leaderboards(bool $redact): array
    {
        $leaderboards = $this->referrals->leaderboards(15);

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

    private function scope(): GraphScope
    {
        $tenant = Filament::getTenant();
        $tenantKey = $tenant instanceof Model ? $tenant->getKey() : null;
        $tenantId = is_int($tenantKey) || is_string($tenantKey) ? (string) $tenantKey : null;

        return new GraphScope(
            tenantId: $tenantId,
            limit: $this->config->maxNodesPerView(),
        );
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
}
