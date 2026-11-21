<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\EntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\SharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\EntityCluster;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\SharedEdge;
use SolutionForest\FilamentNetworkExplorer\Data\SharedGroup;
use SolutionForest\FilamentNetworkExplorer\Data\SharedInsights;
use SolutionForest\FilamentNetworkExplorer\Data\SharedNode;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Adapter that keeps the existing entity map and referral explorer on the
 * public graph API.
 *
 * The read-model tables are materialised by an importer, so rebuilding this
 * source only refreshes the revision marker; the importer owns the table writes.
 */
final readonly class ReadModelGraphSource implements GraphSource, SharedGraphSource
{
    public function __construct(
        private NetworkExplorerConfig $config,
        private GraphRevision $revisions,
        private EntityGraphSource $entities,
    ) {}

    public function revision(GraphDefinition $graph): string
    {
        $tables = $this->config->tables();

        return $graph->stringOption('read_model') === 'referral'
            ? $this->revisions->forGraph(
                $graph->name,
                $tables->referralStats,
                $tables->referralClosure,
                $tables->entityLinks,
                $tables->entityAttributeLinks,
            )
            : $this->revisions->forGraph(
                $graph->name,
                $tables->entityClusters,
                $tables->entityClusterMembers,
                $tables->entityLinks,
            );
    }

    public function rebuild(GraphDefinition $graph, bool $full = false): GraphRebuildResult
    {
        return new GraphRebuildResult(
            graph: $graph->name,
            revision: $this->revision($graph),
        );
    }

    public function groups(GraphScope $scope): array
    {
        $groups = [];

        foreach ($this->entities->clusters($scope) as $cluster) {
            $groups[] = $this->sharedGroup($cluster);
        }

        return $groups;
    }

    public function group(string $groupId, GraphScope $scope): ?SharedGroup
    {
        $cluster = $this->entities->cluster($groupId, $scope);

        if (! $cluster instanceof EntityCluster) {
            return null;
        }

        return $this->sharedGroup($cluster, true);
    }

    public function insights(): SharedInsights
    {
        return new SharedInsights(computedAt: now()->toIso8601String());
    }

    public function known(array $ids): array
    {
        $table = $this->config->tables()->entityClusterMembers;

        if ($ids === [] || ! Schema::hasTable($table)) {
            return [];
        }

        $known = [];

        foreach (array_chunk($ids, 400) as $slice) {
            $rows = DB::table($table)->select('entity_id')->whereIn('entity_id', $slice)->get();

            foreach ($rows as $row) {
                $id = Row::string(Row::toArray($row), 'entity_id');

                if ($id !== '') {
                    $known[] = $id;
                }
            }
        }

        return $known;
    }

    private function sharedGroup(EntityCluster $cluster, bool $withDetail = false): SharedGroup
    {
        $partnerCounts = [];

        if ($withDetail) {
            foreach ($cluster->links as $link) {
                $partnerCounts[$link->entityA] = ($partnerCounts[$link->entityA] ?? 0) + 1;
                $partnerCounts[$link->entityB] = ($partnerCounts[$link->entityB] ?? 0) + 1;
            }
        }

        $members = [];

        foreach ($cluster->entities as $entity) {
            $members[] = new SharedNode(
                id: $entity->id,
                sharedCount: $entity->attributeCount,
                partnerCount: $partnerCounts[$entity->id] ?? 0,
                groupId: $cluster->id,
            );
        }

        $edges = [];

        if ($withDetail) {
            foreach ($cluster->links as $link) {
                $edges[] = new SharedEdge($link->entityA, $link->entityB, $link->weight);
            }
        }

        return new SharedGroup(
            id: $cluster->id,
            size: $cluster->entityCount,
            edgeCount: count($edges),
            totalWeight: $cluster->sharedAttributeCount,
            maxWeight: 0,
            members: $members,
            edges: $edges,
        );
    }
}
