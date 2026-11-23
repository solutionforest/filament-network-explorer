<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphQuickLookSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralEdge;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetworkSummary;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNode;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookRelation;
use SolutionForest\FilamentNetworkExplorer\Sources\Directed\UnionFind;
use SolutionForest\FilamentNetworkExplorer\Support\LiveTableRevision;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\RequestMemo;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Serves a `tree` graph live from the host's Eloquent model.
 *
 * This is the direct-source mode: no `network_graph_*` tables and no rebuild.
 * Each request reads up to `direct.max_nodes` rows and derives the connected
 * networks, depth, direct counts and downstream reach in PHP. That is fine for
 * small and medium datasets, but it is not the precomputed path that meets the
 * 10M-user budgets.
 *
 * Unavailable by design: cached insights and the shared-entity flag. The
 * leaderboards are computed live from the parent column (an indexed GROUP BY),
 * and the downstream leaderboard is omitted because it needs a full walk.
 */
final class DirectTreeGraphSource implements GraphQuickLookSource, GraphSource, ReferralGraphSource
{
    public function __construct(
        private readonly GraphDefinition $graph,
        private readonly NetworkExplorerConfig $config,
    ) {}

    public function revision(?GraphDefinition $graph = null): string
    {
        $graph ??= $this->graph;
        $table = $this->table();
        $model = $this->model();

        $parentKey = $graph->parentKey;

        if ($table === null || $model === null || $parentKey === null) {
            return md5('direct|missing|'.$graph->name);
        }

        return md5(LiveTableRevision::of($table, [$model->getKeyName(), $parentKey])
            .'|'.($graph->stringOption('self_key') ?? '')
            .'|'.($graph->stringOption('self_reason_key') ?? ''));
    }

    public function rebuild(GraphDefinition $graph, bool $full = false): GraphRebuildResult
    {
        return new GraphRebuildResult(
            graph: $graph->name,
            revision: $this->revision($graph),
        );
    }

    public function networks(GraphScope $scope): array
    {
        $parents = $this->parents();

        if ($parents === null) {
            return [];
        }

        $summaries = [];

        foreach ($this->components($parents) as $ids) {
            $summary = $this->summary($ids, $parents);

            if ($scope->search !== null && $scope->search !== ''
                && stripos($summary->id, $scope->search) === false) {
                continue;
            }

            $summaries[] = $summary;
        }

        usort($summaries, static fn (ReferralNetworkSummary $a, ReferralNetworkSummary $b): int => [$b->size, $a->id] <=> [$a->size, $b->id]);

        return array_slice($summaries, max(0, $scope->offset), max(1, $scope->limit));
    }

    public function network(string $networkId, GraphScope $scope): ?ReferralNetwork
    {
        $parents = $this->parents();

        if ($parents === null) {
            return null;
        }

        $ids = $this->componentContaining($parents, $networkId);

        if ($ids === null) {
            return null;
        }

        $nodes = $this->nodesFor($ids, $parents, $scope);
        $indexes = array_fill_keys(array_map(static fn (ReferralNode $node): string => $node->id, $nodes), true);

        return new ReferralNetwork(
            summary: $this->summary($ids, $parents),
            nodes: $nodes,
            edges: $this->edgesFor($ids, $parents, $scope, $indexes),
        );
    }

    public function nodes(string $networkId, GraphScope $scope): array
    {
        $parents = $this->parents();

        if ($parents === null) {
            return [];
        }

        $ids = $this->componentContaining($parents, $networkId);

        return $ids === null ? [] : $this->nodesFor($ids, $parents, $scope);
    }

    public function edges(string $networkId, GraphScope $scope): array
    {
        $parents = $this->parents();

        if ($parents === null) {
            return [];
        }

        $ids = $this->componentContaining($parents, $networkId);

        return $ids === null ? [] : $this->edgesFor($ids, $parents, $scope);
    }

    public function leaderboards(int $limit): array
    {
        return [
            'direct' => $this->directLeaderboard($limit),
            // Downstream reach needs a full walk, so direct mode omits it.
            'downstream' => [],
        ];
    }

    public function quickLook(string $node, int $limit): ?QuickLook
    {
        $parents = $this->parents();

        if ($parents === null || ! array_key_exists($node, $parents)) {
            return null;
        }

        $ids = $this->componentContaining($parents, $node);

        if ($ids === null) {
            return null;
        }

        $limit = max(1, min(100, $limit));
        $analysis = $this->analyse($ids, $parents);
        $relations = [];
        $parent = $parents[$node] ?? null;

        if ($parent !== null && $parent !== $node && array_key_exists($parent, $parents)) {
            $relations[] = new QuickLookRelation($parent, 'parent');
        }

        $children = [];

        foreach ($ids as $id) {
            if ($id !== $node && ($parents[$id] ?? null) === $node) {
                $children[] = $id;
            }
        }

        usort($children, fn (string $a, string $b): int => [
            $analysis['downstream'][$b] ?? 0,
            $a,
        ] <=> [
            $analysis['downstream'][$a] ?? 0,
            $b,
        ]);

        $included = array_slice($children, 0, $limit);

        foreach ($included as $child) {
            $relations[] = new QuickLookRelation($child, 'child', $analysis['downstream'][$child] ?? 0);
        }

        $direct = $analysis['direct'][$node] ?? 0;

        return new QuickLook(
            graph: $this->graph->name,
            kind: GraphKind::Tree->value,
            nodeId: $node,
            groupId: $analysis['id'],
            stats: [
                'Depth' => $analysis['depth'][$node] ?? 0,
                'Direct referrals' => $direct,
                'Total downstream' => $analysis['downstream'][$node] ?? 0,
                'In a cycle' => $analysis['cycle'][$node] ?? false,
                'Self-referral' => $this->selfReason($node) ?? ($analysis['self'][$node] ?? false),
            ],
            relations: $relations,
            moreRelations: max(0, $direct - count($included)),
        );
    }

    public function quickLookFocus(string $node): ?string
    {
        $parents = $this->parents();

        if ($parents === null || ! array_key_exists($node, $parents)) {
            return null;
        }

        $ids = $this->componentContaining($parents, $node);

        return $ids === null ? null : $this->canonical($ids);
    }

    /**
     * @return array<string, string|null>|null
     */
    private function parents(): ?array
    {
        // Per request: this source lives in the graph manager, which a
        // long-running worker keeps, and direct mode must stay live.
        return RequestMemo::current()->remember('direct:loadParents:'.$this->graph->name, fn (): ?array => $this->loadParents());
    }

    /**
     * @return array<string, string|null>|null
     */
    private function loadParents(): ?array
    {
        $table = $this->table();
        $model = $this->model();

        if ($table === null || $model === null || $this->graph->parentKey === null) {
            return null;
        }

        $keyName = $model->getKeyName();
        $parentKey = $this->graph->parentKey;
        $selfKey = $this->graph->stringOption('self_key');
        $reasonKey = $this->graph->stringOption('self_reason_key');

        if ($selfKey !== null && ! Schema::hasColumn($table, $selfKey)) {
            $selfKey = null;
        }

        if ($reasonKey !== null && ! Schema::hasColumn($table, $reasonKey)) {
            $reasonKey = null;
        }

        $cap = $this->config->directMaxNodes();
        $columns = [$keyName, $parentKey];

        if ($selfKey !== null) {
            $columns[] = $selfKey;
        }

        if ($reasonKey !== null) {
            $columns[] = $reasonKey;
        }

        $rows = DB::table($table)
            ->select($columns)
            ->orderBy($keyName)
            ->limit($cap + 1)
            ->get();

        if (count($rows) > $cap) {
            return null;
        }

        $parents = [];
        $self = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::id($data, $keyName);

            if ($id === '') {
                continue;
            }

            $parent = Row::id($data, $parentKey);
            $parents[$id] = $parent === '' ? null : $parent;

            if ($selfKey !== null && Row::int($data, $selfKey) === 1) {
                $self[$id] = $reasonKey === null ? '' : trim(Row::string($data, $reasonKey));
            }
        }

        RequestMemo::current()->put('direct:self:'.$this->graph->name, $self);

        return $parents;
    }

    private function selfReason(string $id): ?string
    {
        $flagged = RequestMemo::current()->get('direct:self:'.$this->graph->name);
        $reason = is_array($flagged) ? ($flagged[$id] ?? null) : null;

        return is_string($reason) && $reason !== '' ? $reason : null;
    }

    /**
     * @param  array<string, string|null>  $parents
     * @return list<list<string>>
     */
    private function components(array $parents): array
    {
        $union = new UnionFind;

        foreach (array_keys($parents) as $id) {
            $id = (string) $id;
            $parent = $parents[$id] ?? null;
            $union->add($id);

            if ($parent !== null && $parent !== $id && array_key_exists($parent, $parents)) {
                $union->union($id, $parent);
            }
        }

        return array_values($union->groups());
    }

    /**
     * @param  array<string, string|null>  $parents
     * @return list<string>|null
     */
    private function componentContaining(array $parents, string $nodeId): ?array
    {
        foreach ($this->components($parents) as $ids) {
            if (in_array($nodeId, $ids, true)) {
                return $ids;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, string|null>  $parents
     */
    private function summary(array $ids, array $parents): ReferralNetworkSummary
    {
        $analysis = $this->analyse($ids, $parents);

        return new ReferralNetworkSummary(
            id: $analysis['id'],
            size: count($ids),
            rootIds: $analysis['roots'],
            maxDepth: $analysis['maxDepth'],
            maxDirectReferrals: $analysis['maxDirect'],
            maxDownstreamReach: $analysis['maxDownstream'],
            selfReferralCount: $analysis['selfCount'],
            cycleCount: $analysis['cycleCount'],
        );
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, string|null>  $parents
     * @return list<ReferralNode>
     */
    private function nodesFor(array $ids, array $parents, GraphScope $scope): array
    {
        $analysis = $this->analyse($ids, $parents);
        $nodes = [];

        foreach ($ids as $id) {
            if ($scope->search !== null && $scope->search !== ''
                && stripos($id, $scope->search) === false) {
                continue;
            }

            $nodes[] = new ReferralNode(
                id: $id,
                depth: $analysis['depth'][$id] ?? null,
                directReferrals: $analysis['direct'][$id] ?? 0,
                downstreamReach: $analysis['downstream'][$id] ?? 0,
                selfReferral: $analysis['self'][$id] ?? false,
                selfReason: $this->selfReason($id),
                inCycle: $analysis['cycle'][$id] ?? false,
            );
        }

        usort($nodes, static fn (ReferralNode $a, ReferralNode $b): int => [
            $a->depth ?? PHP_INT_MAX,
            $a->id,
        ] <=> [
            $b->depth ?? PHP_INT_MAX,
            $b->id,
        ]);

        return array_slice($nodes, max(0, $scope->offset), max(1, $scope->limit));
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, string|null>  $parents
     * @param  array<string, bool>|null  $allowed
     * @return list<ReferralEdge>
     */
    private function edgesFor(array $ids, array $parents, GraphScope $scope, ?array $allowed = null): array
    {
        $inComponent = array_fill_keys($ids, true);
        $edges = [];

        foreach ($ids as $id) {
            $parent = $parents[$id] ?? null;

            if ($parent === null || $parent === $id || ! isset($inComponent[$parent])) {
                continue;
            }

            if ($allowed !== null && ! isset($allowed[$id])) {
                continue;
            }

            $edges[] = new ReferralEdge(referrerId: $parent, inviteeId: $id);
        }

        usort($edges, static fn (ReferralEdge $a, ReferralEdge $b): int => [
            $a->referrerId,
            $a->inviteeId,
        ] <=> [
            $b->referrerId,
            $b->inviteeId,
        ]);

        return array_slice($edges, max(0, $scope->offset), max(1, $scope->limit));
    }

    /**
     * Derive depth, direct counts, downstream reach and cycle flags for one
     * connected component. The parent pointers form a functional graph, so a
     * component has at most one cycle; breaking one edge on it makes a forest.
     *
     * @param  list<string>  $ids
     * @param  array<string, string|null>  $parents
     * @return array{id: string, roots: list<string>, depth: array<string, int>, direct: array<string, int>, downstream: array<string, int>, self: array<string, bool>, cycle: array<string, bool>, maxDepth: int, maxDirect: int, maxDownstream: int, selfCount: int, cycleCount: int}
     */
    private function analyse(array $ids, array $parents): array
    {
        $inComponent = array_fill_keys($ids, true);
        /** @var array<string, string|null> $effective */
        $effective = [];
        $self = [];
        $flagged = RequestMemo::current()->get('direct:self:'.$this->graph->name);
        $flagged = is_array($flagged) ? $flagged : [];

        foreach ($ids as $id) {
            $parent = $parents[$id] ?? null;

            if ($parent === null || $parent === $id || ! isset($inComponent[$parent])) {
                $effective[$id] = null;
            } else {
                $effective[$id] = $parent;
            }

            $self[$id] = ($parent !== null && $parent === $id) || array_key_exists($id, $flagged);
        }

        $cycle = [];
        $roots = [];

        foreach ($ids as $id) {
            if ($effective[$id] === null) {
                $roots[] = $id;
            }
        }

        if ($roots === []) {
            $cycle = $this->cycleNodes($effective);

            if ($cycle !== []) {
                $break = $this->canonical($cycle);
                $effective[$break] = null;
                $roots[] = $break;
            }
        }

        sort($roots);

        /** @var array<string, list<string>> $children */
        $children = [];

        foreach ($ids as $id) {
            $parent = $effective[$id];

            if ($parent !== null) {
                $children[$parent][] = $id;
            }
        }

        $depth = [];
        $order = [];
        $queue = $roots;

        foreach ($roots as $root) {
            $depth[$root] = 0;
        }

        while ($queue !== []) {
            $node = array_shift($queue);
            $order[] = $node;
            $next = ($depth[$node] ?? 0) + 1;

            foreach ($children[$node] ?? [] as $child) {
                if (isset($depth[$child])) {
                    continue;
                }

                $depth[$child] = $next;
                $queue[] = $child;
            }
        }

        $subtree = [];

        foreach ($ids as $id) {
            $subtree[$id] = 1;
        }

        foreach (array_reverse($order) as $node) {
            $parent = $effective[$node];

            if ($parent !== null && isset($subtree[$parent])) {
                $subtree[$parent] += $subtree[$node];
            }
        }

        $direct = [];
        $downstream = [];
        $maxDepth = 0;
        $maxDirect = 0;
        $maxDownstream = 0;

        foreach ($ids as $id) {
            $childIds = $children[$id] ?? [];
            $direct[$id] = count($childIds);
            $downstream[$id] = max(0, ($subtree[$id] ?? 1) - 1);

            $maxDepth = max($maxDepth, $depth[$id] ?? 0);
            $maxDirect = max($maxDirect, $direct[$id]);
            $maxDownstream = max($maxDownstream, $downstream[$id]);
        }

        $selfCount = count(array_filter($self));
        $cycleCount = count($cycle);

        return [
            'id' => $this->canonical($ids),
            'roots' => $roots,
            'depth' => $depth,
            'direct' => $direct,
            'downstream' => $downstream,
            'self' => $self,
            'cycle' => array_fill_keys($cycle, true),
            'maxDepth' => $maxDepth,
            'maxDirect' => $maxDirect,
            'maxDownstream' => $maxDownstream,
            'selfCount' => $selfCount,
            'cycleCount' => $cycleCount,
        ];
    }

    /**
     * The nodes inside the single cycle of a component with no root.
     *
     * @param  array<string, string|null>  $effective
     * @return list<string>
     */
    private function cycleNodes(array $effective): array
    {
        $start = $this->canonical(array_map('strval', array_keys($effective)));
        $path = [];
        $index = [];
        $node = $start;

        while (true) {
            if (isset($index[$node])) {
                return array_slice($path, $index[$node]);
            }

            $index[$node] = count($path);
            $path[] = $node;

            $parent = $effective[$node] ?? null;

            if ($parent === null) {
                return [];
            }

            $node = $parent;
        }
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
     * @return list<array{id: string, count: int}>
     */
    private function directLeaderboard(int $limit): array
    {
        $table = $this->table();
        $model = $this->model();

        if ($table === null || $model === null || $this->graph->parentKey === null) {
            return [];
        }

        $parentKey = $this->graph->parentKey;
        $rows = DB::table($table)
            ->select($parentKey)
            ->selectRaw('count(*) as aggregate')
            ->whereNotNull($parentKey)
            ->whereColumn($parentKey, '<>', $model->getKeyName())
            ->groupBy($parentKey)
            ->orderByDesc('aggregate')
            ->orderBy($parentKey)
            ->limit(max(1, $limit))
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::id($data, $parentKey);

            if ($id === '') {
                continue;
            }

            $entries[] = ['id' => $id, 'count' => Row::int($data, 'aggregate')];
        }

        return $entries;
    }

    private function table(): ?string
    {
        $model = $this->model();

        if ($model === null) {
            return null;
        }

        $table = $model->getTable();

        return $this->config->hasTable($table) ? $table : null;
    }

    private function model(): ?Model
    {
        /** @var class-string<Model>|null $class */
        $class = $this->graph->model;

        if ($class === null) {
            return null;
        }

        return new $class;
    }
}
