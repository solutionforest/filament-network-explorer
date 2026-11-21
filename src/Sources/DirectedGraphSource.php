<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Contracts\FollowGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\EgoNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\FollowCommunity;
use SolutionForest\FilamentNetworkExplorer\Data\FollowInsights;
use SolutionForest\FilamentNetworkExplorer\Data\FollowNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Sources\Directed\DirectedRebuilder;
use SolutionForest\FilamentNetworkExplorer\Sources\Directed\EgoNetworkLoader;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Serves a `directed` graph built from an application's pivot table.
 *
 * A rebuild ([`network-graph:rebuild`]) writes edges, per-node degrees and
 * communities into the plugin's graph tables. Requests read those aggregates
 * and expand a bounded ego network; the whole graph is never sent.
 */
final class DirectedGraphSource implements FollowGraphSource, GraphSource
{
    private const COMMUNITY_LIMIT = 100;

    public function __construct(
        private readonly GraphDefinition $graph,
        private readonly NetworkExplorerConfig $config,
        private readonly DirectedRebuilder $builder,
        private readonly EgoNetworkLoader $egoLoader,
        private readonly GraphRevision $revisions,
    ) {}

    public function revision(GraphDefinition $graph): string
    {
        $tables = $this->config->tables();

        return $this->revisions->forGraph(
            $graph->name,
            $tables->graphEdges,
            $tables->graphDirectedNodes,
            $tables->graphCommunities,
            $tables->graphInsights,
        );
    }

    public function rebuild(GraphDefinition $graph, bool $full = false): GraphRebuildResult
    {
        return $this->builder->rebuild($graph, $full);
    }

    public function communities(GraphScope $scope): array
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphCommunities) || ! $this->config->hasTable($tables->graphDirectedNodes)) {
            return [];
        }

        $limit = max(1, min($scope->limit > 0 ? $scope->limit : self::COMMUNITY_LIMIT, self::COMMUNITY_LIMIT));

        $rows = DB::table($tables->graphCommunities)
            ->select('community_id', 'size', 'edge_count', 'mutual_edge_count', 'max_in_degree')
            ->where('graph', $this->graph->name)
            ->orderByDesc('size')
            ->orderBy('community_id')
            ->limit($limit)
            ->get();

        $communities = [];
        $ids = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'community_id');

            if ($id === '') {
                continue;
            }

            $ids[] = $id;
            $communities[$id] = new FollowCommunity(
                id: $id,
                size: Row::int($data, 'size'),
                edgeCount: Row::int($data, 'edge_count'),
                mutualEdgeCount: Row::int($data, 'mutual_edge_count'),
                maxInDegree: Row::int($data, 'max_in_degree'),
            );
        }

        if ($ids === []) {
            return [];
        }

        $members = $this->members($ids);
        $result = [];

        foreach ($communities as $id => $community) {
            $result[] = new FollowCommunity(
                id: $community->id,
                size: $community->size,
                edgeCount: $community->edgeCount,
                mutualEdgeCount: $community->mutualEdgeCount,
                maxInDegree: $community->maxInDegree,
                members: $members[$id] ?? [],
            );
        }

        return $result;
    }

    public function ego(string $nodeId, int $hops, GraphScope $scope): ?EgoNetwork
    {
        return $this->egoLoader->load($this->graph, $nodeId, $hops, $scope);
    }

    public function insights(): FollowInsights
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphInsights)) {
            return new FollowInsights;
        }

        $row = DB::table($tables->graphInsights)
            ->where('graph', $this->graph->name)
            ->where('key', 'follows')
            ->first();

        if (! is_object($row)) {
            return new FollowInsights;
        }

        $value = Row::toArray($row)['value'] ?? null;
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? FollowInsights::fromArray($decoded) : new FollowInsights;
    }

    /**
     * The highest in-degree members of each community, bounded per community.
     *
     * @param  list<string>  $communityIds
     * @return array<string, list<FollowNode>>
     */
    private function members(array $communityIds): array
    {
        $tables = $this->config->tables();
        $perCommunity = $this->config->followCommunityMembers();
        $members = [];

        foreach (array_chunk($communityIds, 100) as $slice) {
            // One LIMIT per community, unioned into a single statement. A
            // window function over `community_id IN (...)` has to number every
            // member of those communities (one huge community reads the whole
            // table) even when it only returns six rows; a bounded scan per
            // community stops at the limit.
            $selects = [];
            $bindings = [];

            foreach ($slice as $index => $communityId) {
                $selects[] = 'SELECT * FROM (
                    SELECT community_id, node_id, in_degree, out_degree, mutual_count
                    FROM '.$tables->graphDirectedNodes.'
                    WHERE graph = ? AND community_id = ?
                    ORDER BY in_degree DESC
                    LIMIT ?
                ) AS community_'.$index;
                $bindings[] = $this->graph->name;
                $bindings[] = $communityId;
                $bindings[] = $perCommunity;
            }

            $rows = DB::select(implode(' UNION ALL ', $selects), $bindings);

            foreach ($rows as $row) {
                if (! is_object($row)) {
                    continue;
                }

                $data = Row::toArray($row);
                $community = Row::string($data, 'community_id');
                $id = Row::string($data, 'node_id');

                if ($community === '' || $id === '') {
                    continue;
                }

                $members[$community][] = new FollowNode(
                    id: $id,
                    inDegree: Row::int($data, 'in_degree'),
                    outDegree: Row::int($data, 'out_degree'),
                    mutualCount: Row::int($data, 'mutual_count'),
                    communityId: $community,
                );
            }
        }

        return $members;
    }
}
