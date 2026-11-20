<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\EntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\Coordinates;
use SolutionForest\FilamentNetworkExplorer\Data\EntityCluster;
use SolutionForest\FilamentNetworkExplorer\Data\EntityLink;
use SolutionForest\FilamentNetworkExplorer\Data\EntityNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Generic source that reads the plugin's optional read-model tables.
 *
 * This is the default binding: install the package, run the migrations, import
 * data (for example with the demo importer), and the explorer has a working
 * data source without writing any integration code. Applications with an
 * existing schema can rebind the contract instead.
 */
final class ReadModelEntityGraphSource implements EntityGraphSource
{
    public function __construct(private readonly NetworkExplorerConfig $config) {}

    public function clusters(GraphScope $scope): array
    {
        $table = $this->config->tables()->entityClusters;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->orderBy('rank')
            ->orderBy('id')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $clusters = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);

            $clusters[] = $this->mapCluster($data);
        }

        return $clusters;
    }

    public function cluster(string $clusterId, GraphScope $scope): ?EntityCluster
    {
        $table = $this->config->tables()->entityClusters;

        if (! Schema::hasTable($table)) {
            return null;
        }

        $row = DB::table($table)->where('id', $clusterId)->first();

        if (! is_object($row)) {
            return null;
        }

        $entities = $this->entities($clusterId, $scope);
        $links = $this->links($clusterId, $scope);

        return $this->mapCluster(Row::toArray($row), $entities, $links);
    }

    public function entities(string $clusterId, GraphScope $scope): array
    {
        $table = $this->config->tables()->entityClusterMembers;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->where('cluster_id', $clusterId)
            ->orderBy('entity_id')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $entities = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);

            $entities[] = new EntityNode(
                id: Row::string($data, 'entity_id'),
                fingerprint: Row::string($data, 'fingerprint'),
                model: Row::string($data, 'model'),
                os: Row::string($data, 'os'),
                attributeCount: Row::int($data, 'attribute_count'),
                attributes: Row::stringList($data, 'attributes'),
                position: $this->coordinates($data),
            );
        }

        return $entities;
    }

    public function attributes(string $entityId, GraphScope $scope): array
    {
        $table = $this->config->tables()->entityClusterMembers;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $row = DB::table($table)
            ->where('entity_id', $entityId)
            ->orderBy('cluster_id')
            ->first();

        if (! is_object($row)) {
            return [];
        }

        return Row::stringList(Row::toArray($row), 'attributes');
    }

    public function links(string $clusterId, GraphScope $scope): array
    {
        $table = $this->config->tables()->entityLinks;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->where('cluster_id', $clusterId)
            ->orderBy('entity_a')
            ->orderBy('entity_b')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $links = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);

            $links[] = new EntityLink(
                entityA: Row::string($data, 'entity_a'),
                entityB: Row::string($data, 'entity_b'),
                weight: Row::int($data, 'weight'),
            );
        }

        return $links;
    }

    public function revision(): string
    {
        $tables = $this->config->tables();

        $parts = [
            $this->tableRevision($tables->entityClusters),
            $this->tableRevision($tables->entityClusterMembers),
            $this->tableRevision($tables->entityLinks),
        ];

        return md5(implode('|', $parts));
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<EntityNode>  $entities
     * @param  list<EntityLink>  $links
     */
    private function mapCluster(array $data, array $entities = [], array $links = []): EntityCluster
    {
        return new EntityCluster(
            id: Row::string($data, 'id'),
            rank: Row::int($data, 'rank'),
            entityCount: Row::int($data, 'entity_count'),
            attributeCount: Row::int($data, 'attribute_count'),
            sharedAttributeCount: Row::int($data, 'shared_attribute_count'),
            duplicateNameCount: Row::int($data, 'duplicate_name_count'),
            severity: Row::string($data, 'severity', 'low'),
            entities: $entities,
            links: $links,
            center: $this->center($entities),
        );
    }

    /**
     * @param  list<EntityNode>  $entities
     */
    private function center(array $entities): ?Coordinates
    {
        $count = 0;
        $x = 0.0;
        $y = 0.0;
        $z = 0.0;

        foreach ($entities as $entity) {
            if (! $entity->position instanceof Coordinates) {
                continue;
            }

            $count++;
            $x += $entity->position->x;
            $y += $entity->position->y;
            $z += $entity->position->z;
        }

        if ($count === 0) {
            return null;
        }

        return new Coordinates($x / $count, $y / $count, $z / $count);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function coordinates(array $data): ?Coordinates
    {
        $x = Row::float($data, 'x');
        $y = Row::float($data, 'y');
        $z = Row::float($data, 'z');

        if ($x === null || $y === null || $z === null) {
            return null;
        }

        return new Coordinates($x, $y, $z);
    }

    private function tableRevision(string $table): string
    {
        if (! Schema::hasTable($table)) {
            return 'missing';
        }

        $max = DB::table($table)->max('updated_at');

        return is_scalar($max) ? (string) $max : 'null';
    }
}
