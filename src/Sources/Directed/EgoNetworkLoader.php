<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources\Directed;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Data\EgoNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\FollowEdge;
use SolutionForest\FilamentNetworkExplorer\Data\FollowNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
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

        if (! $this->config->hasTable($tables->graphDirectedNodes) || ! $this->config->hasTable($tables->graphEdges)) {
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
            $this->config->followEgoMaxNodes(),
        ));
        $edgeBudget = max(100, $maxNodes * 4);
        $expandMaxDegree = $this->config->followEgoExpandMaxDegree();

        $hopByNode = [$nodeId => 0];
        $frontier = [$nodeId];
        $moreIn = [];
        $moreOut = [];
        $skipped = 0;
        $hubNotExpanded = false;
        /** @var array<string, bool> $edgeMap */
        $edgeMap = [];
        /** @var array<string, FollowNode> $nodeInfo */
        $nodeInfo = [$nodeId => $this->followNode(Row::toArray($root), $nodeId)];

        for ($hop = 1; $hop <= $hops && $frontier !== []; $hop++) {
            $incoming = $this->neighbours($tables->graphEdges, $tables->graphDirectedNodes, $graph->name, 'to_id', 'from_id', $frontier, $fanout, $nodeInfo);
            $outgoing = $this->neighbours($tables->graphEdges, $tables->graphDirectedNodes, $graph->name, 'from_id', 'to_id', $frontier, $fanout, $nodeInfo);
            $next = [];

            foreach ($frontier as $anchor) {
                $includedIn = count($incoming[$anchor] ?? []);
                $includedOut = count($outgoing[$anchor] ?? []);
                $degree = $nodeInfo[$anchor] ?? null;

                if ($degree instanceof FollowNode) {
                    $moreIn[$anchor] = max(0, $degree->inDegree - $includedIn);
                    $moreOut[$anchor] = max(0, $degree->outDegree - $includedOut);
                }

                foreach ($incoming[$anchor] ?? [] as $neighbour) {
                    $key = $neighbour['id']."\x1f".$anchor;
                    $edgeMap[$key] = ($edgeMap[$key] ?? false) || $neighbour['mutual'];
                }

                foreach ($outgoing[$anchor] ?? [] as $neighbour) {
                    $key = $anchor."\x1f".$neighbour['id'];
                    $edgeMap[$key] = ($edgeMap[$key] ?? false) || $neighbour['mutual'];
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

                    if ($hop >= $hops) {
                        continue;
                    }

                    // A hub stays visible as a node but is not expanded: its
                    // "+N more" counts already explain the omitted neighbours,
                    // and ranking a million edges for its top 50 would blow the
                    // cold-request budget.
                    $degree = $nodeInfo[$id] ?? null;

                    if ($degree instanceof FollowNode && max($degree->inDegree, $degree->outDegree) > $expandMaxDegree) {
                        $hubNotExpanded = true;

                        continue;
                    }

                    $next[$id] = true;
                }
            }

            $frontier = array_map('strval', array_keys($next));
        }

        $ids = array_map('strval', array_keys($hopByNode));
        $nodes = $this->nodes($nodeInfo, $ids, $hopByNode, $moreIn, $moreOut, $nodeId);
        [$edges, $omittedEdges] = $this->collectEdges($edgeMap, $hopByNode, $edgeBudget);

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
            truncated: $anyMore || $skipped > 0 || $omittedEdges > 0 || $hubNotExpanded,
            omittedNodes: $skipped,
            omittedEdges: $omittedEdges,
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function followNode(array $data, string $id): FollowNode
    {
        $community = Row::string($data, 'community_id');

        return new FollowNode(
            id: $id,
            inDegree: Row::int($data, 'in_degree'),
            outDegree: Row::int($data, 'out_degree'),
            mutualCount: Row::int($data, 'mutual_count'),
            communityId: $community === '' ? null : $community,
        );
    }

    /**
     * One direction of a frontier, limited per anchor.
     *
     * The query joins the per-node aggregates so the same statement returns
     * the neighbour's degree, community and mutual count. That removes a
     * separate degree query per hop (and per 400 ids) while keeping exactly
     * two statements per frontier level.
     *
     * @param  list<string>  $frontier
     * @param  array<string, FollowNode>  $nodeInfo
     * @return array<string, list<array{id: string, mutual: bool}>>
     */
    private function neighbours(string $edges, string $nodes, string $graph, string $anchor, string $neighbour, array $frontier, int $fanout, array &$nodeInfo): array
    {
        $result = [];

        if ($frontier === []) {
            return $result;
        }

        if (count($frontier) === 1) {
            $rows = DB::table($edges.' as e')
                ->select('e.'.$neighbour.' as neighbour', 'e.mutual', 'd.in_degree', 'd.out_degree', 'd.mutual_count', 'd.community_id')
                ->leftJoin($nodes.' as d', function (JoinClause $join) use ($graph, $neighbour): void {
                    $join->on('d.node_id', '=', 'e.'.$neighbour)
                        ->where('d.graph', '=', $graph);
                })
                ->where('e.graph', $graph)
                ->where('e.'.$anchor, $frontier[0])
                ->orderBy('e.'.$neighbour)
                ->limit($fanout)
                ->get();

            foreach ($rows as $row) {
                $this->record($result, $nodeInfo, $frontier[0], Row::toArray($row), 'neighbour');
            }

            return $result;
        }

        foreach (array_chunk($frontier, 200) as $slice) {
            $placeholders = implode(',', array_fill(0, count($slice), '?'));

            $rows = DB::select(
                'SELECT ranked.anchor, ranked.neighbour, ranked.mutual,
                        d.in_degree, d.out_degree, d.mutual_count, d.community_id
                 FROM (
                    SELECT '.$anchor.' AS anchor, '.$neighbour.' AS neighbour, mutual,
                           ROW_NUMBER() OVER (PARTITION BY '.$anchor.' ORDER BY '.$neighbour.') AS rn
                    FROM '.$edges.'
                    WHERE graph = ? AND '.$anchor.' IN ('.$placeholders.')
                 ) AS ranked
                 LEFT JOIN '.$nodes.' d ON d.graph = ? AND d.node_id = ranked.neighbour
                 WHERE ranked.rn <= ?',
                [$graph, ...$slice, $graph, $fanout],
            );

            foreach ($rows as $row) {
                if (! is_object($row)) {
                    continue;
                }

                $data = Row::toArray($row);
                $anchorId = Row::string($data, 'anchor');

                if ($anchorId === '') {
                    continue;
                }

                $this->record($result, $nodeInfo, $anchorId, $data, 'neighbour');
            }
        }

        return $result;
    }

    /**
     * @param  array<string, list<array{id: string, mutual: bool}>>  $result
     * @param  array<string, FollowNode>  $nodeInfo
     * @param  array<array-key, mixed>  $data
     */
    private function record(array &$result, array &$nodeInfo, string $anchor, array $data, string $key): void
    {
        $id = Row::string($data, $key);

        if ($id === '') {
            return;
        }

        $nodeInfo[$id] ??= $this->followNode($data, $id);
        $result[$anchor][] = ['id' => $id, 'mutual' => $this->boolValue($data['mutual'] ?? null)];
    }

    /**
     * @param  array<string, FollowNode>  $nodeInfo
     * @param  list<string>  $ids
     * @param  array<string, int>  $hopByNode
     * @param  array<string, int>  $moreIn
     * @param  array<string, int>  $moreOut
     * @return list<FollowNode>
     */
    private function nodes(array $nodeInfo, array $ids, array $hopByNode, array $moreIn, array $moreOut, string $rootId): array
    {
        $nodes = [];

        foreach ($ids as $id) {
            $node = $nodeInfo[$id] ?? new FollowNode(id: $id);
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
     * Turn the traversal's discovered edges into payload edges.
     *
     * The neighbour queries already returned every edge the ego network
     * walks, so this no longer re-reads `graph_edges` with two large `IN`
     * lists per 400 ids (which dominated the cold request at scale).
     *
     * @param  array<string, bool>  $edgeMap
     * @param  array<string, int>  $hopByNode
     * @return array{0: list<FollowEdge>, 1: int}
     */
    private function collectEdges(array $edgeMap, array $hopByNode, int $budget): array
    {
        ksort($edgeMap);
        $keys = [];

        foreach ($edgeMap as $key => $mutual) {
            [$from, $to] = explode("\x1f", $key, 2);

            if ($from === '' || $to === '' || ! isset($hopByNode[$from]) || ! isset($hopByNode[$to])) {
                continue;
            }

            $keys[] = [$from, $to, $mutual];
        }

        $total = count($keys);
        $edges = [];

        foreach ($keys as [$from, $to, $mutual]) {
            if (count($edges) >= $budget) {
                break;
            }

            $edges[] = new FollowEdge(fromId: $from, toId: $to, mutual: $mutual);
        }

        return [$edges, max(0, $total - count($edges))];
    }

    private function boolValue(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't';
    }
}
