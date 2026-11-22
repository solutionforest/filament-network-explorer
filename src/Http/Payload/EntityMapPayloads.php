<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Payload;

use SolutionForest\FilamentNetworkExplorer\Contracts\EntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Data\Coordinates;
use SolutionForest\FilamentNetworkExplorer\Data\EntityCluster;
use SolutionForest\FilamentNetworkExplorer\Data\EntityNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * JSON for the entity relationship map.
 */
final readonly class EntityMapPayloads extends Payloads
{
    public function __construct(
        GraphManager $graphs,
        NetworkExplorerConfig $config,
        ClientIdCodec $codec,
        private EntityGraphSource $entities,
        private GraphSearch $search,
    ) {
        parent::__construct($graphs, $config, $codec);
    }

    /**
     * The `entity_map` block of the overview.
     *
     * @return array<string, mixed>
     */
    public function overview(GraphScope $scope, bool $redact, bool $include): array
    {
        $clusters = [];
        $entities = 0;
        $attributes = 0;

        foreach ($include ? $this->entities->clusters($scope) : [] as $cluster) {
            $clusters[] = $this->entityClusterSummary($cluster, $redact);
            $entities += $cluster->entityCount;
            $attributes += $cluster->attributeCount;
        }

        return [
            'clusters' => $clusters,
            'totals' => ['clusters' => count($clusters), 'entities' => $entities, 'attributes' => $attributes],
        ];
    }

    public function revision(): string
    {
        return $this->entities->revision();
    }

    public function cluster(string $clusterId, GraphScope $scope, bool $redact): ?GraphPayload
    {
        $cluster = $this->entities->cluster($clusterId, $scope);

        if (! $cluster instanceof EntityCluster) {
            return null;
        }

        $data = [
            'cluster' => $this->entityCluster($cluster, $redact),
        ];

        return $this->payload($data, $redact, $this->entities->revision());
    }

    public function entityAttributes(string $entityId, bool $redact): ?GraphPayload
    {
        $entity = $this->search->entity($entityId);

        if (! $entity instanceof EntityNode) {
            return null;
        }

        $data = [
            'entity' => $this->entityNode($entity, $redact),
            'attributes' => $this->displayIds($entity->attributes, $redact),
        ];

        return $this->payload($data, $redact, $this->entities->revision());
    }

    /**
     * @return array<string, mixed>
     */
    private function entityClusterSummary(EntityCluster $cluster, bool $redact): array
    {
        $data = [
            'id' => $this->routableId($cluster->id, $redact),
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
            'id' => $this->routableId($cluster->id, $redact),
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
            'id' => $this->routableId($entity->id, $redact),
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
}
