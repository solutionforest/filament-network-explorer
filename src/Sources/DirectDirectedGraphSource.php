<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Contracts\FollowGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphQuickLookSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\EgoNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\FollowCommunity;
use SolutionForest\FilamentNetworkExplorer\Data\FollowEdge;
use SolutionForest\FilamentNetworkExplorer\Data\FollowInsights;
use SolutionForest\FilamentNetworkExplorer\Data\FollowNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookRelation;
use SolutionForest\FilamentNetworkExplorer\Sources\Directed\UnionFind;
use SolutionForest\FilamentNetworkExplorer\Support\LiveTableRevision;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Serves a `directed` graph live from the host's pivot table.
 *
 * This is the direct-source mode: no `network_graph_*` tables and no rebuild.
 * Communities are the connected components of the undirected projection,
 * computed on demand from at most `direct.max_edges` pivot rows. The ego
 * network expands level by level through bounded window queries, so a
 * celebrity's million followers never become a million-row PHP array.
 *
 * Unavailable by design: the cached following insights (most followed, fastest
 * growing, spam-like, follow rings). Fetch one person's live ego network
 * instead; that is what direct mode is for.
 */
final class DirectDirectedGraphSource implements FollowGraphSource, GraphQuickLookSource, GraphSource
{
    private const COMMUNITY_LIMIT = 100;

    public function __construct(
        private readonly GraphDefinition $graph,
        private readonly NetworkExplorerConfig $config,
    ) {}

    public function revision(GraphDefinition $graph): string
    {
        $table = $this->table();

        if ($table === null || $this->graph->pivotFrom === null || $this->graph->pivotTo === null) {
            return md5('direct|missing|'.$graph->name);
        }

        return LiveTableRevision::of($table, [$this->graph->pivotFrom, $this->graph->pivotTo]);
    }

    public function rebuild(GraphDefinition $graph, bool $full = false): GraphRebuildResult
    {
        return new GraphRebuildResult(
            graph: $graph->name,
            revision: $this->revision($graph),
        );
    }

    public function communities(GraphScope $scope): array
    {
        $edges = $this->edges();

        if ($edges === []) {
            return [];
        }

        $union = new UnionFind;
        $in = [];
        $out = [];
        $edgeSet = [];
        $selfLoops = [];

        foreach ($edges as $edge) {
            $union->add($edge['from']);
            $union->add($edge['to']);
            $union->union($edge['from'], $edge['to']);
            $out[$edge['from']] = ($out[$edge['from']] ?? 0) + 1;
            $in[$edge['to']] = ($in[$edge['to']] ?? 0) + 1;

            if ($edge['from'] === $edge['to']) {
                $selfLoops[$edge['from']] = true;
            }

            $edgeSet[$edge['from']."\x1f".$edge['to']] = true;
        }

        $mutual = [];

        foreach ($edges as $edge) {
            if ($edge['from'] < $edge['to']
                && isset($edgeSet[$edge['to']."\x1f".$edge['from']])) {
                $mutual[$edge['from']."\x1f".$edge['to']] = true;
            }
        }

        $mutualCount = [];

        foreach (array_keys($mutual) as $key) {
            [$left, $right] = explode("\x1f", (string) $key, 2);
            $mutualCount[$left] = ($mutualCount[$left] ?? 0) + 1;
            $mutualCount[$right] = ($mutualCount[$right] ?? 0) + 1;
        }

        $groups = $union->groups();
        $edgeCountByRoot = [];
        $mutualByRoot = [];

        foreach ($edges as $edge) {
            $root = $union->find($edge['from']);
            $edgeCountByRoot[$root] = ($edgeCountByRoot[$root] ?? 0) + 1;

            if ($edge['from'] < $edge['to'] && isset($edgeSet[$edge['to']."\x1f".$edge['from']])) {
                $mutualByRoot[$root] = ($mutualByRoot[$root] ?? 0) + 1;
            }
        }

        $communities = [];

        foreach ($groups as $root => $members) {
            $id = $this->canonical($members);
            $maxIn = 0;

            foreach ($members as $member) {
                $maxIn = max($maxIn, $this->degree($in, $member));
            }

            $sorted = $members;
            usort($sorted, static fn (string $a, string $b): int => [
                $in[$b] ?? 0,
                $a,
            ] <=> [
                $in[$a] ?? 0,
                $b,
            ]);

            $memberNodes = [];

            foreach (array_slice($sorted, 0, $this->config->followCommunityMembers()) as $member) {
                $memberNodes[] = new FollowNode(
                    id: $member,
                    inDegree: $this->degree($in, $member),
                    outDegree: $this->degree($out, $member),
                    mutualCount: $this->degree($mutualCount, $member),
                    communityId: $id,
                );
            }

            $communities[] = new FollowCommunity(
                id: $id,
                size: count($members),
                edgeCount: $edgeCountByRoot[$root] ?? 0,
                mutualEdgeCount: $mutualByRoot[$root] ?? 0,
                maxInDegree: $maxIn,
                members: $memberNodes,
            );
        }

        usort($communities, static fn (FollowCommunity $a, FollowCommunity $b): int => [
            $b->size,
            $a->id,
        ] <=> [
            $a->size,
            $b->id,
        ]);

        $limit = max(1, min(
            $scope->limit > 0 ? $scope->limit : self::COMMUNITY_LIMIT,
            self::COMMUNITY_LIMIT,
        ));

        return array_slice($communities, max(0, $scope->offset), $limit);
    }

    public function ego(string $nodeId, int $hops, GraphScope $scope): ?EgoNetwork
    {
        $table = $this->table();

        if ($table === null || ! $this->exists($table, $nodeId)) {
            return null;
        }

        $hops = max(1, min(5, $hops));
        $fanout = max(1, $this->config->followEgoFanout());
        $maxNodes = max(1, min(
            $scope->limit > 0 ? $scope->limit : $this->config->maxNodesPerView(),
            $this->config->maxNodesPerView(),
            $this->config->followEgoMaxNodes(),
        ));
        $edgeBudget = max(100, $maxNodes * 4);

        $hopByNode = [$nodeId => 0];
        $frontier = [$nodeId];
        $edges = [];
        $skipped = 0;

        for ($hop = 1; $hop <= $hops && $frontier !== []; $hop++) {
            $outgoing = $this->neighbours($table, 'from', 'to', $frontier, $fanout);
            $incoming = $this->neighbours($table, 'to', 'from', $frontier, $fanout);
            $next = [];

            foreach ($frontier as $anchor) {
                foreach ($outgoing[$anchor] ?? [] as $neighbour) {
                    $edges[$anchor."\x1f".$neighbour] = true;
                }

                foreach ($incoming[$anchor] ?? [] as $neighbour) {
                    $edges[$neighbour."\x1f".$anchor] = true;
                }

                foreach ([...($outgoing[$anchor] ?? []), ...($incoming[$anchor] ?? [])] as $neighbour) {
                    if (isset($hopByNode[$neighbour])) {
                        continue;
                    }

                    if (count($hopByNode) >= $maxNodes) {
                        $skipped++;

                        continue;
                    }

                    $hopByNode[$neighbour] = $hop;

                    if ($hop < $hops) {
                        $next[$neighbour] = true;
                    }
                }
            }

            $frontier = array_map('strval', array_keys($next));
        }

        $ids = array_map('strval', array_keys($hopByNode));
        [$in, $out, $among] = $this->degrees($table, $ids);
        $mutualCount = [];

        foreach ($among as $key => $_) {
            $key = (string) $key;
            [$left, $right] = explode("\x1f", $key, 2);

            if (isset($among[$right."\x1f".$left])) {
                $mutualCount[$left] = ($mutualCount[$left] ?? 0) + 1;
                $mutualCount[$right] = ($mutualCount[$right] ?? 0) + 1;
            }
        }

        foreach ($mutualCount as $id => $count) {
            $mutualCount[$id] = intdiv($count, 2);
        }

        $includedIn = [];
        $includedOut = [];

        foreach (array_keys($edges) as $key) {
            $key = (string) $key;
            [$from, $to] = explode("\x1f", $key, 2);
            $includedOut[$from] = ($includedOut[$from] ?? 0) + 1;
            $includedIn[$to] = ($includedIn[$to] ?? 0) + 1;
        }

        $nodes = [];

        foreach ($ids as $id) {
            $nodes[] = new FollowNode(
                id: $id,
                inDegree: $this->degree($in, $id),
                outDegree: $this->degree($out, $id),
                mutualCount: $this->degree($mutualCount, $id),
                hop: $hopByNode[$id] ?? null,
                moreIn: max(0, $this->degree($in, $id) - $this->degree($includedIn, $id)),
                moreOut: max(0, $this->degree($out, $id) - $this->degree($includedOut, $id)),
            );
        }

        usort($nodes, static fn (FollowNode $a, FollowNode $b): int => [
            $a->hop ?? PHP_INT_MAX,
            $a->id,
        ] <=> [
            $b->hop ?? PHP_INT_MAX,
            $b->id,
        ]);

        $nodeSet = array_fill_keys($ids, true);
        $networkEdges = [];
        $omittedEdges = 0;

        foreach (array_keys($edges) as $key) {
            $key = (string) $key;
            [$from, $to] = explode("\x1f", $key, 2);

            if (! isset($nodeSet[$from]) || ! isset($nodeSet[$to])) {
                continue;
            }

            if (count($networkEdges) >= $edgeBudget) {
                $omittedEdges++;

                continue;
            }

            $networkEdges[] = new FollowEdge(
                fromId: $from,
                toId: $to,
                mutual: isset($edges[$to."\x1f".$from]),
            );
        }

        $hasMore = false;

        foreach ($nodes as $node) {
            if ($node->moreIn > 0 || $node->moreOut > 0) {
                $hasMore = true;

                break;
            }
        }

        return new EgoNetwork(
            rootId: $nodeId,
            hops: $hops,
            nodes: $nodes,
            edges: $networkEdges,
            truncated: $hasMore || $skipped > 0 || $omittedEdges > 0,
            omittedNodes: $skipped,
            omittedEdges: $omittedEdges,
        );
    }

    public function insights(): FollowInsights
    {
        // Insights need a batch walk, which is exactly what direct mode omits.
        return new FollowInsights;
    }

    public function quickLook(string $node, int $limit): ?QuickLook
    {
        $table = $this->table();
        $from = $this->graph->pivotFrom;
        $to = $this->graph->pivotTo;

        if ($table === null || $from === null || $to === null || ! $this->exists($table, $node)) {
            return null;
        }

        $limit = max(1, min(100, $limit));
        $half = max(1, intdiv($limit + 1, 2));
        $outgoing = $this->neighbourIds($table, $from, $to, $node, $half);
        $incoming = $this->neighbourIds($table, $to, $from, $node, $half);
        $mutualOut = $this->mutualNeighbours($table, $to, $from, $node, $outgoing, $from);
        $mutualIn = $this->mutualNeighbours($table, $from, $to, $node, $incoming, $to);
        $relations = [];

        foreach ($outgoing as $id) {
            $relations[] = new QuickLookRelation($id, 'follows', 0, isset($mutualOut[$id]));
        }

        foreach ($incoming as $id) {
            $relations[] = new QuickLookRelation($id, 'follower', 0, isset($mutualIn[$id]));
        }

        $in = $this->countEdges($table, $to, $node);
        $out = $this->countEdges($table, $from, $node);

        return new QuickLook(
            graph: $this->graph->name,
            kind: GraphKind::Directed->value,
            nodeId: $node,
            groupId: null,
            stats: [
                'Followers' => $in,
                'Following' => $out,
                'Mutual' => $this->mutualCount($table, $from, $to, $node),
            ],
            relations: $relations,
            moreRelations: max(0, $in + $out - count($relations)),
        );
    }

    public function quickLookFocus(string $node): ?string
    {
        $table = $this->table();

        if ($table === null || ! $this->exists($table, $node)) {
            return null;
        }

        return $node;
    }

    /**
     * @return list<string>
     */
    private function neighbourIds(string $table, string $anchor, string $neighbour, string $node, int $limit): array
    {
        $rows = DB::table($table)
            ->select($neighbour)
            ->where($anchor, $node)
            ->orderBy($neighbour)
            ->limit(max(1, $limit))
            ->get();

        $ids = [];

        foreach ($rows as $row) {
            $id = Row::id(Row::toArray($row), $neighbour);

            if ($id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * The subset of `$ids` that forms a mutual edge with `$node`.
     *
     * For outgoing neighbours the fixed side is `to = node`; for incoming
     * neighbours it is `from = node`. `$returnColumn` is the neighbour column
     * in the result.
     *
     * @param  list<string>  $ids
     * @return array<string, bool>
     */
    private function mutualNeighbours(
        string $table,
        string $fixedColumn,
        string $otherColumn,
        string $node,
        array $ids,
        string $returnColumn,
    ): array {
        if ($ids === []) {
            return [];
        }

        $rows = DB::table($table)
            ->select($returnColumn)
            ->where($fixedColumn, $node)
            ->whereIn($otherColumn, $ids)
            ->get();

        $found = [];

        foreach ($rows as $row) {
            $id = Row::id(Row::toArray($row), $returnColumn);

            if ($id !== '') {
                $found[$id] = true;
            }
        }

        return $found;
    }

    private function countEdges(string $table, string $column, string $node): int
    {
        return (int) DB::table($table)->where($column, $node)->count();
    }

    private function mutualCount(string $table, string $from, string $to, string $node): int
    {
        $outgoing = DB::table($table)
            ->select($to)
            ->where($from, $node)
            ->get();

        $ids = [];

        foreach ($outgoing as $row) {
            $id = Row::id(Row::toArray($row), $to);

            if ($id !== '') {
                $ids[] = $id;
            }
        }

        if ($ids === []) {
            return 0;
        }

        $count = 0;

        foreach (array_chunk($ids, 400) as $slice) {
            $count += DB::table($table)
                ->where($to, $node)
                ->whereIn($from, $slice)
                ->count();
        }

        return $count;
    }

    /**
     * @return list<array{from: string, to: string}>
     */
    private function edges(): array
    {
        $table = $this->table();
        $from = $this->graph->pivotFrom;
        $to = $this->graph->pivotTo;

        if ($table === null || $from === null || $to === null) {
            return [];
        }

        $cap = $this->config->directMaxEdges();
        $rows = DB::table($table)
            ->select([$from, $to])
            ->orderBy($from)
            ->orderBy($to)
            ->limit($cap + 1)
            ->get();

        if (count($rows) > $cap) {
            return [];
        }

        $edges = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $left = Row::id($data, $from);
            $right = Row::id($data, $to);

            if ($left === '' || $right === '') {
                continue;
            }

            $edges[] = ['from' => $left, 'to' => $right];
        }

        return $edges;
    }

    /**
     * At most `$fanout` neighbours per frontier node, in one window query.
     *
     * @param  list<string>  $frontier
     * @return array<string, list<string>>
     */
    private function neighbours(string $table, string $anchor, string $neighbour, array $frontier, int $fanout): array
    {
        if ($frontier === []) {
            return [];
        }

        $grammar = DB::connection()->getQueryGrammar();
        $anchorColumn = $anchor === 'from' ? (string) $this->graph->pivotFrom : (string) $this->graph->pivotTo;
        $neighbourColumn = $neighbour === 'from' ? (string) $this->graph->pivotFrom : (string) $this->graph->pivotTo;
        $wrappedAnchor = $grammar->wrap($anchorColumn);
        $wrappedNeighbour = $grammar->wrap($neighbourColumn);
        $wrappedTable = $grammar->wrapTable($table);
        $placeholders = implode(', ', array_fill(0, count($frontier), '?'));

        $sql = "select anchor, neighbour from (
            select {$wrappedAnchor} as anchor, {$wrappedNeighbour} as neighbour,
                   row_number() over (partition by {$wrappedAnchor} order by {$wrappedNeighbour}) as rn
            from {$wrappedTable}
            where {$wrappedAnchor} in ({$placeholders})
        ) as ranked where rn <= ?";

        $rows = DB::select($sql, [...$frontier, $fanout]);
        $result = [];

        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }

            $data = Row::toArray($row);
            $key = Row::id($data, 'anchor');
            $value = Row::id($data, 'neighbour');

            if ($key === '' || $value === '') {
                continue;
            }

            $result[$key][] = $value;
        }

        return $result;
    }

    /**
     * Degrees for the included ids: incoming, outgoing and the directed edges
     * among them (used for mutual counts).
     *
     * @param  list<string>  $ids
     * @return array{0: array<string, int>, 1: array<string, int>, 2: array<string, bool>}
     */
    private function degrees(string $table, array $ids): array
    {
        $from = $this->graph->pivotFrom;
        $to = $this->graph->pivotTo;
        $in = [];
        $out = [];
        $among = [];

        if ($from === null || $to === null) {
            return [$in, $out, $among];
        }

        foreach (array_chunk($ids, 400) as $slice) {
            $rows = DB::table($table)
                ->select($to)
                ->selectRaw('count(*) as aggregate')
                ->whereIn($to, $slice)
                ->groupBy($to)
                ->get();

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $id = Row::id($data, $to);

                if ($id !== '') {
                    $in[$id] = Row::int($data, 'aggregate');
                }
            }

            $rows = DB::table($table)
                ->select($from)
                ->selectRaw('count(*) as aggregate')
                ->whereIn($from, $slice)
                ->groupBy($from)
                ->get();

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $id = Row::id($data, $from);

                if ($id !== '') {
                    $out[$id] = Row::int($data, 'aggregate');
                }
            }

            $rows = DB::table($table)
                ->select([$from, $to])
                ->whereIn($from, $slice)
                ->whereIn($to, $ids)
                ->get();

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $left = Row::id($data, $from);
                $right = Row::id($data, $to);

                if ($left !== '' && $right !== '') {
                    $among[$left."\x1f".$right] = true;
                }
            }
        }

        return [$in, $out, $among];
    }

    private function exists(string $table, string $nodeId): bool
    {
        $from = $this->graph->pivotFrom;
        $to = $this->graph->pivotTo;

        if ($from === null || $to === null) {
            return false;
        }

        return DB::table($table)
            ->where($from, $nodeId)
            ->orWhere($to, $nodeId)
            ->exists();
    }

    /**
     * @param  list<string>  $ids
     */
    private function canonical(array $ids): string
    {
        $ids = array_values(array_filter($ids, static fn (string $id): bool => $id !== ''));

        if ($ids === []) {
            return '';
        }

        sort($ids);

        return $ids[0];
    }

    /**
     * @param  array<string, int>  $degrees
     */
    private function degree(array $degrees, string $id): int
    {
        return $degrees[$id] ?? 0;
    }

    private function table(): ?string
    {
        if ($this->graph->pivotTable === null) {
            return null;
        }

        return $this->config->hasTable($this->graph->pivotTable)
            ? $this->graph->pivotTable
            : null;
    }
}
