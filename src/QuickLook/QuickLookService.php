<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\QuickLook;

use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Activity\ActivityTimeline;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphQuickLookSource;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Support\Like;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Builds quick looks and node pickers from the read model.
 *
 * Every query is a primary-key or `(graph, column)` index lookup with a
 * LIMIT, so a quick look stays a handful of indexed reads at any graph size.
 */
final class QuickLookService
{
    public const DEFAULT_LIMIT = 12;

    public function __construct(
        private readonly GraphManager $graphs,
        private readonly NetworkExplorerConfig $config,
        private readonly ActivityTimeline $timeline,
        private readonly ImportedReferralLookup $imported,
    ) {}

    public function look(string $graph, string $node, int $limit = self::DEFAULT_LIMIT, int $activityYears = 5): ?QuickLook
    {
        if (! $this->graphs->has($graph) || trim($node) === '') {
            return null;
        }

        $limit = max(1, min(100, $limit));
        $source = $this->graphs->source($graph);

        if ($source instanceof GraphQuickLookSource) {
            $look = $source->quickLook($node, $limit);
        } else {
            $look = match ($this->graphs->get($graph)->kindName()) {
                GraphKind::Tree->value => $this->tree($graph, $node, $limit),
                GraphKind::Directed->value => $this->directed($graph, $node, $limit),
                GraphKind::Shared->value => $this->shared($graph, $node, $limit),
                default => null,
            };

            if ($look === null && $this->readsImportedReferrals($graph)) {
                $look = $this->imported->look($graph, $node, $limit);
            }
        }

        if (! $look instanceof QuickLook) {
            return null;
        }

        $activity = [];

        foreach ($this->graphs->activities() as $definition) {
            if (in_array($graph, $definition->graphs, true)) {
                $activity[] = $this->timeline->report($definition, $node, $activityYears);
            }
        }

        return $activity === [] ? $look : $look->withActivity($activity);
    }

    /**
     * The id an explorer page expects in `?focus=` for a node.
     *
     * A directed graph focuses the person, so it is the node itself; tree and
     * shared explorers focus a whole network or group, resolved from the read
     * model. Null when the node is not in the graph.
     */
    public function focusId(string $graph, string $node): ?string
    {
        if (! $this->graphs->has($graph) || trim($node) === '') {
            return null;
        }

        $source = $this->graphs->source($graph);

        if ($source instanceof GraphQuickLookSource) {
            return $source->quickLookFocus($node);
        }

        $tables = $this->config->tables();

        $focus = match ($this->graphs->get($graph)->kindName()) {
            GraphKind::Tree->value => $this->nodeColumn($tables->graphNodes, $graph, $node, 'network_id'),
            GraphKind::Directed->value => $this->nodeColumn($tables->graphDirectedNodes, $graph, $node, 'node_id'),
            GraphKind::Shared->value => $this->nodeColumn($tables->graphSharedNodes, $graph, $node, 'group_id'),
            default => null,
        };

        return $focus === null && $this->readsImportedReferrals($graph)
            ? $this->imported->focusId($node)
            : $focus;
    }

    /**
     * Nodes to pick from: the busiest ones, or an id prefix match.
     *
     * @return list<array{id: string, metric: int}>
     */
    public function find(string $graph, string $prefix = '', int $limit = 10): array
    {
        if (! $this->graphs->has($graph)) {
            return [];
        }

        $tables = $this->config->tables();
        [$table, $metric] = match ($this->graphs->get($graph)->kindName()) {
            GraphKind::Tree->value => [$tables->graphNodes, 'downstream_count'],
            GraphKind::Directed->value => [$tables->graphDirectedNodes, 'in_degree'],
            GraphKind::Shared->value => [$tables->graphSharedNodes, 'partner_count'],
            default => [null, null],
        };

        $prefix = mb_substr(trim($prefix), 0, 64);
        $limit = max(1, min(50, $limit));
        $imported = $this->readsImportedReferrals($graph);

        if ($table === null || $metric === null || ! $this->config->hasTable($table)) {
            return $imported ? $this->imported->find($prefix, $limit) : [];
        }

        $query = DB::table($table)
            ->select('node_id', $metric)
            ->where('graph', $graph)
            ->limit($limit);

        if ($prefix === '') {
            $query->orderByDesc($metric)->orderBy('node_id');
        } else {
            Like::where($query, 'node_id', Like::prefix($prefix));
            $query->orderBy('node_id');
        }

        $nodes = [];

        foreach ($query->get() as $row) {
            $data = Row::toArray($row);
            $nodes[] = ['id' => Row::string($data, 'node_id'), 'metric' => Row::int($data, $metric)];
        }

        if ($nodes === [] && $imported) {
            return $this->imported->find($prefix, $limit);
        }

        if ($nodes === [] && $prefix !== '') {
            return $this->namedNodes($graph, $prefix, $limit);
        }

        return $nodes;
    }

    /**
     * @return list<array{id: string, metric: int}>
     */
    private function namedNodes(string $graph, string $term, int $limit): array
    {
        $nodes = [];

        foreach ($this->graphs->nodeCatalog()->search($term, $limit) as $match) {
            if ($this->focusId($graph, $match['id']) === null) {
                continue;
            }

            $nodes[] = ['id' => $match['id'], 'metric' => 0];
        }

        return $nodes;
    }

    /**
     * The bundled `referrals` graph until the application binds its own model.
     */
    private function readsImportedReferrals(string $graph): bool
    {
        $definition = $this->graphs->get($graph);

        return $definition->kindName() === GraphKind::Tree->value
            && $definition->model === null
            && $definition->stringOption('read_model') === 'referral';
    }

    private function tree(string $graph, string $node, int $limit): ?QuickLook
    {
        $table = $this->config->tables()->graphNodes;

        if (! $this->config->hasTable($table)) {
            return null;
        }

        $row = DB::table($table)->where('graph', $graph)->where('node_id', $node)->first();

        if (! is_object($row)) {
            return null;
        }

        $data = Row::toArray($row);
        $parent = Row::string($data, 'parent_id');
        $relations = [];

        if ($parent !== '' && $parent !== $node) {
            $relations[] = new QuickLookRelation($parent, 'parent');
        }

        $children = DB::table($table)
            ->select('node_id', 'downstream_count')
            ->where('graph', $graph)
            ->where('parent_id', $node)
            ->where('node_id', '<>', $node)
            ->orderByDesc('downstream_count')
            ->orderBy('node_id')
            ->limit($limit)
            ->get();

        foreach ($children as $child) {
            $childData = Row::toArray($child);
            $relations[] = new QuickLookRelation(Row::string($childData, 'node_id'), 'child', Row::int($childData, 'downstream_count'));
        }

        $direct = Row::int($data, 'direct_count');
        $network = Row::string($data, 'network_id');

        return new QuickLook(
            graph: $graph,
            kind: GraphKind::Tree->value,
            nodeId: $node,
            groupId: $network === '' ? null : $network,
            stats: [
                'Depth' => Row::int($data, 'depth'),
                'Direct referrals' => $direct,
                'Total downstream' => Row::int($data, 'downstream_count'),
                'In a cycle' => (bool) Row::int($data, 'in_cycle'),
                'Self-referral' => (bool) Row::int($data, 'self_referral'),
            ],
            relations: $relations,
            moreRelations: max(0, $direct - count($children)),
        );
    }

    private function directed(string $graph, string $node, int $limit): ?QuickLook
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphDirectedNodes) || ! $this->config->hasTable($tables->graphEdges)) {
            return null;
        }

        $row = DB::table($tables->graphDirectedNodes)->where('graph', $graph)->where('node_id', $node)->first();

        if (! is_object($row)) {
            return null;
        }

        $data = Row::toArray($row);
        $half = max(1, intdiv($limit + 1, 2));
        $relations = [];

        foreach ([['from_id', 'to_id', 'follows'], ['to_id', 'from_id', 'follower']] as [$anchor, $neighbour, $type]) {
            $edges = DB::table($tables->graphEdges)
                ->select($neighbour, 'mutual')
                ->where('graph', $graph)
                ->where($anchor, $node)
                ->orderByDesc('mutual')
                ->orderBy($neighbour)
                ->limit($half)
                ->get();

            foreach ($edges as $edge) {
                $edgeData = Row::toArray($edge);
                $mutual = $edgeData['mutual'] ?? false;
                $relations[] = new QuickLookRelation(Row::string($edgeData, $neighbour), $type, 0, $mutual === true || $mutual === 1 || $mutual === '1');
            }
        }

        $in = Row::int($data, 'in_degree');
        $out = Row::int($data, 'out_degree');
        $community = Row::string($data, 'community_id');

        return new QuickLook(
            graph: $graph,
            kind: GraphKind::Directed->value,
            nodeId: $node,
            groupId: $community === '' ? null : $community,
            stats: [
                'Followers' => $in,
                'Following' => $out,
                'Mutual' => Row::int($data, 'mutual_count'),
            ],
            relations: $relations,
            moreRelations: max(0, $in + $out - count($relations)),
        );
    }

    private function shared(string $graph, string $node, int $limit): ?QuickLook
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphSharedNodes) || ! $this->config->hasTable($tables->graphPairs)) {
            return null;
        }

        $row = DB::table($tables->graphSharedNodes)->where('graph', $graph)->where('node_id', $node)->first();

        if (! is_object($row)) {
            return null;
        }

        $data = Row::toArray($row);
        $partners = [];

        // Pairs are stored once (node_a, node_b); read both sides.
        foreach ([['node_a', 'node_b'], ['node_b', 'node_a']] as [$anchor, $neighbour]) {
            $pairs = DB::table($tables->graphPairs)
                ->select($neighbour, 'weight')
                ->where('graph', $graph)
                ->where($anchor, $node)
                ->orderByDesc('weight')
                ->orderBy($neighbour)
                ->limit($limit)
                ->get();

            foreach ($pairs as $pair) {
                $pairData = Row::toArray($pair);
                $id = Row::string($pairData, $neighbour);
                $partners[$id] = max($partners[$id] ?? 0, Row::int($pairData, 'weight'));
            }
        }

        uksort($partners, static fn (string $a, string $b): int => [$partners[$b], $a] <=> [$partners[$a], $b]);
        $relations = [];

        foreach (array_slice($partners, 0, $limit, true) as $id => $weight) {
            $relations[] = new QuickLookRelation((string) $id, 'partner', $weight);
        }

        $count = Row::int($data, 'partner_count');
        $group = Row::string($data, 'group_id');

        return new QuickLook(
            graph: $graph,
            kind: GraphKind::Shared->value,
            nodeId: $node,
            groupId: $group === '' ? null : $group,
            stats: [
                'Partners' => $count,
                'Repeat partners' => Row::int($data, 'repeat_partner_count'),
                'Things shared' => Row::int($data, 'shared_count'),
            ],
            relations: $relations,
            moreRelations: max(0, $count - count($relations)),
        );
    }

    private function nodeColumn(string $table, string $graph, string $node, string $column): ?string
    {
        if (! $this->config->hasTable($table)) {
            return null;
        }

        $row = DB::table($table)
            ->select($column)
            ->where('graph', $graph)
            ->where('node_id', $node)
            ->first();

        if (! is_object($row)) {
            return null;
        }

        $value = Row::string(Row::toArray($row), $column);

        return $value === '' ? null : $value;
    }
}
