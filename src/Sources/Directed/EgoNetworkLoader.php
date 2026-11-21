<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources\Directed;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Data\EgoNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\FollowEdge;
use SolutionForest\FilamentNetworkExplorer\Data\FollowNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\ReadModelTables;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Loads a bounded k-hop ego network.
 *
 * Each frontier level costs two indexed queries (followers and followees)
 * keyed by a window function that keeps at most `follow.ego.fanout` neighbours
 * per node. The total node count is capped by `max_nodes_per_view`, and edges
 * are capped separately, so a person with a million followers still returns a
 * small payload plus explicit "+N more" counts.
 */
final readonly class EgoNetworkLoader
{
    public function __construct(private NetworkExplorerConfig $config) {}

    public function load(GraphDefinition $graph, string $nodeId, int $hops, GraphScope $scope): ?EgoNetwork
    {
        $tables = $this->config->tables();

        if (! Schema::hasTable($tables->graphDirectedNodes) || ! Schema::hasTable($tables->graphEdges)) {
            return null;
        }

        $root = DB::table($tables->graphDirectedNodes)
            ->where('graph', $graph->name)
            ->where('node_id', $nodeId)
            ->first();

        if (! is_object($root)) {
            return null;
        }

        $hops = max(1, min(5, $hops));
        $fanout = $this->config->followEgoFanout();
        $maxNodes = max(1, min(
            $scope->limit > 0 ? $scope->limit : $this->config->maxNodesPerView(),
            $this->config->maxNodesPerView(),
        ));
        $edgeBudget = max(100, $maxNodes * 4);

        $hopByNode = [$nodeId => 0];
        $frontier = [$nodeId];
        $moreIn = [];
        $moreOut = [];
        $skipped = 0;

        for ($hop = 1; $hop <= $hops && $frontier !== []; $hop++) {
            $degrees = $this->degrees($graph->name, $tables, $frontier);
            $incoming = $this->neighbours($tables->graphEdges, $graph->name, 'to_id', 'from_id', $frontier, $fanout);
            $outgoing = $this->neighbours($tables->graphEdges, $graph->name, 'from_id', 'to_id', $frontier, $fanout);
            $next = [];

            foreach ($frontier as $anchor) {
                $includedIn = count($incoming[$anchor] ?? []);
                $includedOut = count($outgoing[$anchor] ?? []);
                $degree = $degrees[$anchor] ?? null;

                if ($degree instanceof FollowNode) {
                    $moreIn[$anchor] = max(0, $degree->inDegree - $includedIn);
                    $moreOut[$anchor] = max(0, $degree->outDegree - $includedOut);
                }

                foreach ([...($incoming[$anchor] ?? []), ...($outgoing[$anchor] ?? [])] as $neighbour) {
                    $id = $neighbour['id'];

                    if (isset($hopByNode[$id])) {
                        continue;
                    }

                    if (count($hopByNode) >= $maxNodes) {
                        $skipped++;

                        continue;
                    }

                    $hopByNode[$id] = $hop;
                    $next[$id] = true;
                }
            }

            $frontier = array_keys($next);
        }

        $ids = array_keys($hopByNode);
        $nodes = $this->nodes($graph->name, $tables, $ids, $hopByNode, $moreIn, $moreOut, $nodeId);
        [$edges, $omittedEdges] = $this->edges($graph->name, $tables, array_map('strval', $ids), $edgeBudget);

        $anyMore = false;

        foreach ([...array_values($moreIn), ...array_values($moreOut)] as $count) {
            if ($count > 0) {
                $anyMore = true;

                break;
            }
        }

        return new EgoNetwork(
            rootId: $nodeId,
            hops: $hops,
            nodes: $nodes,
            edges: $edges,
            truncated: $anyMore || $skipped > 0 || $omittedEdges > 0,
            omittedNodes: $skipped,
            omittedEdges: $omittedEdges,
        );
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, FollowNode>
     */
    private function degrees(string $graph, ReadModelTables $tables, array $ids): array
    {
        $degrees = [];

        foreach (array_chunk($ids, 400) as $slice) {
            $rows = DB::table($tables->graphDirectedNodes)
                ->select('node_id', 'in_degree', 'out_degree', 'mutual_count', 'community_id')
                ->where('graph', $graph)
                ->whereIn('node_id', $slice)
                ->get();

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $id = Row::string($data, 'node_id');

                if ($id === '') {
                    continue;
                }

                $community = Row::string($data, 'community_id');

                $degrees[$id] = new FollowNode(
                    id: $id,
                    inDegree: Row::int($data, 'in_degree'),
                    outDegree: Row::int($data, 'out_degree'),
                    mutualCount: Row::int($data, 'mutual_count'),
                    communityId: $community === '' ? null : $community,
                );
            }
        }

        return $degrees;
    }

    /**
     * One direction of a frontier, limited per anchor.
     *
     * @param  list<string>  $frontier
     * @return array<string, list<array{id: string, mutual: bool}>>
     */
    private function neighbours(string $edges, string $graph, string $anchor, string $neighbour, array $frontier, int $fanout): array
    {
        $result = [];

        if ($frontier === []) {
            return $result;
        }

        if (count($frontier) === 1) {
            $rows = DB::table($edges)
                ->select($neighbour.' as neighbour', 'mutual')
                ->where('graph', $graph)
                ->where($anchor, $frontier[0])
                ->orderBy($neighbour)
                ->limit($fanout)
                ->get();

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $id = Row::string($data, 'neighbour');

                if ($id !== '') {
                    $result[$frontier[0]][] = ['id' => $id, 'mutual' => $this->boolValue($data['mutual'] ?? null)];
                }
            }

            return $result;
        }

        foreach (array_chunk($frontier, 200) as $slice) {
            $placeholders = implode(',', array_fill(0, count($slice), '?'));

            $rows = DB::select(
                'SELECT anchor, neighbour, mutual FROM (
                    SELECT '.$anchor.' AS anchor, '.$neighbour.' AS neighbour, mutual,
                           ROW_NUMBER() OVER (PARTITION BY '.$anchor.' ORDER BY '.$neighbour.') AS rn
                    FROM '.$edges.'
                    WHERE graph = ? AND '.$anchor.' IN ('.$placeholders.')
                ) AS ranked WHERE rn <= ?',
                [$graph, ...$slice, $fanout],
            );

            foreach ($rows as $row) {
                if (! is_object($row)) {
                    continue;
                }

                $data = Row::toArray($row);
                $anchorId = Row::string($data, 'anchor');
                $id = Row::string($data, 'neighbour');

                if ($anchorId === '' || $id === '') {
                    continue;
                }

                $result[$anchorId][] = ['id' => $id, 'mutual' => $this->boolValue($data['mutual'] ?? null)];
            }
        }

        return $result;
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, int>  $hopByNode
     * @param  array<string, int>  $moreIn
     * @param  array<string, int>  $moreOut
     * @return list<FollowNode>
     */
    private function nodes(string $graph, ReadModelTables $tables, array $ids, array $hopByNode, array $moreIn, array $moreOut, string $rootId): array
    {
        $degrees = $this->degrees($graph, $tables, $ids);

        foreach ($ids as $id) {
            if (! isset($degrees[$id])) {
                $degrees[$id] = new FollowNode(id: $id);
            }
        }

        $nodes = [];

        foreach ($ids as $id) {
            $node = $degrees[$id];
            $in = $moreIn[$id] ?? 0;
            $out = $moreOut[$id] ?? 0;

            if ($in > 0 || $out > 0 || $id === $rootId) {
                $node = $node->withOmitted($in, $out);
            }

            $nodes[] = $node->withHop($hopByNode[$id] ?? null);
        }

        return $nodes;
    }

    /**
     * @param  list<string>  $ids
     * @return array{0: list<FollowEdge>, 1: int}
     */
    private function edges(string $graph, ReadModelTables $tables, array $ids, int $budget): array
    {
        $edges = [];
        $total = 0;

        foreach (array_chunk($ids, 400) as $slice) {
            $total += DB::table($tables->graphEdges)
                ->where('graph', $graph)
                ->whereIn('from_id', $slice)
                ->whereIn('to_id', $slice)
                ->count();
        }

        foreach (array_chunk($ids, 400) as $slice) {
            if (count($edges) >= $budget) {
                break;
            }

            $rows = DB::table($tables->graphEdges)
                ->select('from_id', 'to_id', 'mutual')
                ->where('graph', $graph)
                ->whereIn('from_id', $slice)
                ->whereIn('to_id', $slice)
                ->orderBy('from_id')
                ->orderBy('to_id')
                ->limit($budget - count($edges))
                ->get();

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $from = Row::string($data, 'from_id');
                $to = Row::string($data, 'to_id');

                if ($from === '' || $to === '') {
                    continue;
                }

                $edges[] = new FollowEdge(
                    fromId: $from,
                    toId: $to,
                    mutual: $this->boolValue($data['mutual'] ?? null),
                );
            }
        }

        return [$edges, max(0, $total - count($edges))];
    }

    private function boolValue(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't';
    }
}
