<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphInsightSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphInsights;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralEdge;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetworkSummary;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNode;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Sources\ModelTree\TreeRebuilder;
use SolutionForest\FilamentNetworkExplorer\Support\Like;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Serves a `tree` graph built from an application's own Eloquent model.
 *
 * A rebuild ([`network-graph:rebuild`]) writes per-node aggregates into the
 * plugin's graph tables. Requests only read those aggregates, so opening the
 * referral explorer never walks the referral tree.
 */
final class ModelTreeGraphSource implements GraphInsightSource, GraphSource, ReferralGraphSource
{
    public function __construct(
        private readonly GraphDefinition $graph,
        private readonly NetworkExplorerConfig $config,
        private readonly TreeRebuilder $builder,
        private readonly GraphRevision $revisions,
    ) {}

    public function revision(?GraphDefinition $graph = null): string
    {
        $graph ??= $this->graph;
        $tables = $this->config->tables();

        return $this->revisions->forGraph(
            $graph->name,
            $tables->graphNodes,
            $tables->graphNetworks,
            $tables->graphInsights,
        );
    }

    public function rebuild(GraphDefinition $graph, bool $full = false): GraphRebuildResult
    {
        return $this->builder->rebuild($graph, $full);
    }

    public function networks(GraphScope $scope): array
    {
        $table = $this->config->tables()->graphNetworks;

        if (! $this->config->hasTable($table)) {
            return [];
        }

        $query = DB::table($table)
            ->where('graph', $this->graph->name)
            ->orderByDesc('size')
            ->orderBy('network_id');

        if ($scope->search !== null && $scope->search !== '') {
            Like::where($query, 'network_id', Like::contains($scope->search));
        }

        $rows = $query
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $networks = [];

        foreach ($rows as $row) {
            $networks[] = $this->summary(Row::toArray($row));
        }

        return $networks;
    }

    public function network(string $networkId, GraphScope $scope): ?ReferralNetwork
    {
        $table = $this->config->tables()->graphNetworks;

        if (! $this->config->hasTable($table)) {
            return null;
        }

        $row = DB::table($table)
            ->where('graph', $this->graph->name)
            ->where('network_id', $networkId)
            ->first();

        if (! is_object($row)) {
            return null;
        }

        $nodes = $this->nodes($networkId, $scope);
        $ids = array_map(static fn (ReferralNode $node): string => $node->id, $nodes);

        return new ReferralNetwork(
            summary: $this->summary(Row::toArray($row)),
            nodes: $nodes,
            edges: $this->edgesFor($networkId, $scope, $ids),
        );
    }

    public function nodes(string $networkId, GraphScope $scope): array
    {
        $table = $this->config->tables()->graphNodes;

        if (! $this->config->hasTable($table)) {
            return [];
        }

        $query = DB::table($table)
            ->select('node_id', 'depth', 'direct_count', 'downstream_count', 'self_referral', 'in_cycle', 'on_shared_entity')
            ->where('graph', $this->graph->name)
            ->where('network_id', $networkId);

        if ($scope->search !== null && $scope->search !== '') {
            Like::where($query, 'node_id', Like::contains($scope->search));
        }

        $rows = $query
            ->orderBy('depth')
            ->orderBy('node_id')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $nodes = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);

            $nodes[] = new ReferralNode(
                id: Row::string($data, 'node_id'),
                depth: Row::int($data, 'depth'),
                directReferrals: Row::int($data, 'direct_count'),
                downstreamReach: Row::int($data, 'downstream_count'),
                onSharedEntity: Row::int($data, 'on_shared_entity') === 1,
                selfReferral: Row::int($data, 'self_referral') === 1,
                inCycle: Row::int($data, 'in_cycle') === 1,
            );
        }

        return $nodes;
    }

    public function edges(string $networkId, GraphScope $scope): array
    {
        return $this->edgesFor($networkId, $scope);
    }

    public function leaderboards(int $limit): array
    {
        return [
            'direct' => $this->leaderboard('direct_count', $limit),
            'downstream' => $this->leaderboard('downstream_count', $limit),
        ];
    }

    public function insights(): GraphInsights
    {
        $table = $this->config->tables()->graphInsights;

        if (! $this->config->hasTable($table)) {
            return new GraphInsights;
        }

        $row = DB::table($table)
            ->where('graph', $this->graph->name)
            ->where('key', 'referral')
            ->first();

        if (! is_object($row)) {
            return new GraphInsights;
        }

        $value = Row::toArray($row)['value'] ?? null;
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? GraphInsights::fromArray($decoded) : new GraphInsights;
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private function summary(array $row): ReferralNetworkSummary
    {
        $root = Row::string($row, 'root_id');

        return new ReferralNetworkSummary(
            id: Row::string($row, 'network_id'),
            size: Row::int($row, 'size'),
            rootIds: $root === '' ? [] : [$root],
            maxDepth: Row::int($row, 'max_depth'),
            maxDirectReferrals: Row::int($row, 'max_direct'),
            maxDownstreamReach: Row::int($row, 'max_downstream'),
            selfReferralCount: Row::int($row, 'self_referral_count'),
            cycleCount: Row::int($row, 'cycle_count'),
            onEntityCount: Row::int($row, 'on_entity_count'),
        );
    }

    /**
     * @return list<array{id: string, count: int}>
     */
    private function leaderboard(string $column, int $limit): array
    {
        $table = $this->config->tables()->graphNodes;

        if (! $this->config->hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->select('node_id', $column)
            ->where('graph', $this->graph->name)
            ->where($column, '>', 0)
            ->orderByDesc($column)
            ->orderBy('node_id')
            ->limit(max(1, $limit))
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'node_id');

            if ($id === '') {
                continue;
            }

            $entries[] = ['id' => $id, 'count' => Row::int($data, $column)];
        }

        return $entries;
    }

    /**
     * @param  list<string>|null  $allowedIds
     * @return list<ReferralEdge>
     */
    private function edgesFor(string $networkId, GraphScope $scope, ?array $allowedIds = null): array
    {
        $table = $this->config->tables()->graphNodes;

        if (! $this->config->hasTable($table) || $allowedIds === []) {
            return [];
        }

        $query = DB::table($table)
            ->select('parent_id', 'node_id')
            ->where('graph', $this->graph->name)
            ->where('network_id', $networkId)
            ->whereNotNull('parent_id')
            ->whereColumn('parent_id', '<>', 'node_id');

        if ($allowedIds !== null) {
            $query->whereIn('parent_id', $allowedIds)->whereIn('node_id', $allowedIds);
        }

        $rows = $query
            ->orderBy('parent_id')
            ->orderBy('node_id')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $edges = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);

            $edges[] = new ReferralEdge(
                referrerId: Row::string($data, 'parent_id'),
                inviteeId: Row::string($data, 'node_id'),
            );
        }

        return $edges;
    }
}
