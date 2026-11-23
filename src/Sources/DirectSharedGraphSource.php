<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphQuickLookSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\SharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\SharedEdge;
use SolutionForest\FilamentNetworkExplorer\Data\SharedGroup;
use SolutionForest\FilamentNetworkExplorer\Data\SharedInsights;
use SolutionForest\FilamentNetworkExplorer\Data\SharedNode;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookRelation;
use SolutionForest\FilamentNetworkExplorer\Sources\Directed\UnionFind;
use SolutionForest\FilamentNetworkExplorer\Support\LiveTableRevision;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Serves a `shared` graph live from the host's pivot table.
 *
 * This is the direct-source mode: no `network_graph_*` tables and no rebuild.
 * Each request reads at most `direct.max_edges` pivot rows, forms bounded pairs
 * (`shared.max_group_size` nodes per shared thing) and derives the connected
 * groups on demand. That is fine for small and medium datasets.
 *
 * Unavailable by design: the cached shared insights (regular squads,
 * suspicious pairs, solo accounts, device overlap). The `known()` lookup and
 * one opened group stay live and bounded.
 */
final class DirectSharedGraphSource implements GraphQuickLookSource, GraphSource, SharedGraphSource
{
    private const GROUP_LIMIT = 100;

    private bool $scanned = false;

    /** @var array{pairs: array<string, array{a: string, b: string, weight: int}>, shared: array<string, int>, partners: array<string, int>, repeats: array<string, int>, groups: list<list<string>>}|null */
    private ?array $scanCache = null;

    public function __construct(
        private readonly GraphDefinition $graph,
        private readonly NetworkExplorerConfig $config,
    ) {}

    public function revision(GraphDefinition $graph): string
    {
        $table = $this->table();

        if ($table === null || $this->graph->nodeKey === null || $this->graph->viaKey === null) {
            return md5('direct|missing|'.$graph->name);
        }

        return LiveTableRevision::of($table, [$this->graph->nodeKey, $this->graph->viaKey]);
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
        $scan = $this->scan();

        if ($scan === null) {
            return [];
        }

        $groups = [];

        foreach ($scan['groups'] as $members) {
            $id = $this->canonical($members);
            $group = $this->summary($id, $members, $scan);

            if ($scope->search !== null && $scope->search !== ''
                && stripos($group->id, $scope->search) === false) {
                continue;
            }

            $groups[] = $group;
        }

        usort($groups, static fn (SharedGroup $a, SharedGroup $b): int => [
            $b->size,
            $b->totalWeight,
            $a->id,
        ] <=> [
            $a->size,
            $a->totalWeight,
            $b->id,
        ]);

        $limit = max(1, min(
            $scope->limit > 0 ? $scope->limit : self::GROUP_LIMIT,
            self::GROUP_LIMIT,
        ));

        return array_slice($groups, max(0, $scope->offset), $limit);
    }

    public function group(string $groupId, GraphScope $scope): ?SharedGroup
    {
        $scan = $this->scan();

        if ($scan === null) {
            return null;
        }

        foreach ($scan['groups'] as $members) {
            if (! in_array($groupId, $members, true)) {
                continue;
            }

            $id = $this->canonical($members);
            $summary = $this->summary($id, $members, $scan);
            $memberLimit = max(1, min(
                $scope->limit > 0 ? $scope->limit : $this->config->maxNodesPerView(),
                $this->config->maxNodesPerView(),
            ));
            $nodes = $this->members($members, $scan, $memberLimit);
            $ids = array_fill_keys(array_map(static fn (SharedNode $node): string => $node->id, $nodes), true);

            return new SharedGroup(
                id: $summary->id,
                size: $summary->size,
                edgeCount: $summary->edgeCount,
                totalWeight: $summary->totalWeight,
                maxWeight: $summary->maxWeight,
                members: $nodes,
                edges: $this->edgesFor($members, $scan, $ids),
            );
        }

        return null;
    }

    public function insights(): SharedInsights
    {
        // Insights need a batch walk, which is exactly what direct mode omits.
        return new SharedInsights;
    }

    public function quickLook(string $node, int $limit): ?QuickLook
    {
        $scan = $this->scan();

        if ($scan === null || (! isset($scan['shared'][$node]) && ! isset($scan['partners'][$node]))) {
            return null;
        }

        $limit = max(1, min(100, $limit));
        $relations = [];
        $partners = [];

        foreach ($scan['pairs'] as $pair) {
            if ($pair['a'] === $node) {
                $partners[$pair['b']] = max($partners[$pair['b']] ?? 0, $pair['weight']);
            } elseif ($pair['b'] === $node) {
                $partners[$pair['a']] = max($partners[$pair['a']] ?? 0, $pair['weight']);
            }
        }

        uksort($partners, static fn (string $a, string $b): int => [
            $partners[$b],
            $a,
        ] <=> [
            $partners[$a],
            $b,
        ]);

        foreach (array_slice($partners, 0, $limit, true) as $id => $weight) {
            $relations[] = new QuickLookRelation((string) $id, 'partner', $weight);
        }

        $partnerCount = $scan['partners'][$node] ?? 0;
        $group = $this->groupFor($node, $scan);

        return new QuickLook(
            graph: $this->graph->name,
            kind: GraphKind::Shared->value,
            nodeId: $node,
            groupId: $group,
            stats: [
                'Partners' => $partnerCount,
                'Repeat partners' => $scan['repeats'][$node] ?? 0,
                'Things shared' => $scan['shared'][$node] ?? 0,
            ],
            relations: $relations,
            moreRelations: max(0, $partnerCount - count($relations)),
        );
    }

    public function quickLookFocus(string $node): ?string
    {
        $scan = $this->scan();

        return $scan === null ? null : $this->groupFor($node, $scan);
    }

    public function known(array $ids): array
    {
        $table = $this->table();
        $node = $this->graph->nodeKey;

        if ($ids === [] || $table === null || $node === null) {
            return [];
        }

        $known = [];

        foreach (array_chunk($ids, 400) as $slice) {
            $rows = DB::table($table)
                ->select($node)
                ->whereIn($node, $slice)
                ->distinct()
                ->get();

            foreach ($rows as $row) {
                $id = Row::id(Row::toArray($row), $node);

                if ($id !== '') {
                    $known[$id] = true;
                }
            }
        }

        return array_map('strval', array_keys($known));
    }

    /**
     * Read the pivot once, form bounded weighted pairs and derive groups.
     *
     * Returns null when the pivot is missing or larger than the direct-mode
     * caps, so the overview degrades to empty rather than loading everything.
     *
     * @return array{pairs: array<string, array{a: string, b: string, weight: int}>, shared: array<string, int>, partners: array<string, int>, repeats: array<string, int>, groups: list<list<string>>}|null
     */
    private function scan(): ?array
    {
        if ($this->scanned) {
            return $this->scanCache;
        }

        $this->scanned = true;
        $this->scanCache = $this->loadScan();

        return $this->scanCache;
    }

    /**
     * @return array{pairs: array<string, array{a: string, b: string, weight: int}>, shared: array<string, int>, partners: array<string, int>, repeats: array<string, int>, groups: list<list<string>>}|null
     */
    private function loadScan(): ?array
    {
        $table = $this->table();
        $node = $this->graph->nodeKey;
        $via = $this->graph->viaKey;

        if ($table === null || $node === null || $via === null) {
            return null;
        }

        $cap = $this->config->directMaxEdges();
        $occurred = $this->occurredKey();
        $windowDays = $this->windowDays();
        $columns = array_values(array_unique(array_filter([$node, $via, $occurred])));

        $query = DB::table($table)
            ->select($columns)
            ->orderBy($via)
            ->orderBy($node)
            ->limit($cap + 1);

        if ($windowDays !== null && $occurred !== null) {
            $query->where($occurred, '>=', now()->subDays($windowDays)->toDateTimeString());
        }

        $rows = $query->get();

        if (count($rows) > $cap) {
            return null;
        }

        $maxGroup = $this->config->sharedMaxGroupSize();
        $minShared = max(1, $this->graph->minShared);
        $shared = [];
        $memberships = [];
        $currentVia = null;
        $seen = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $viaId = Row::id($data, $via);
            $nodeId = Row::id($data, $node);

            if ($viaId === '' || $nodeId === '') {
                continue;
            }

            if ($viaId !== $currentVia) {
                $currentVia = $viaId;
                $memberships[$viaId] = [];
            }

            $key = $viaId."\x1f".$nodeId;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $shared[$nodeId] = ($shared[$nodeId] ?? 0) + 1;

            if (count($memberships[$viaId]) < $maxGroup) {
                $memberships[$viaId][] = $nodeId;
            }
        }

        $pairWeights = [];

        foreach ($memberships as $members) {
            if (count($members) < 2) {
                continue;
            }

            sort($members);
            $count = count($members);

            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    $a = $members[$i];
                    $b = $members[$j];
                    $key = $a."\x1f".$b;
                    $pairWeights[$key] = ($pairWeights[$key] ?? 0) + 1;
                }
            }
        }

        $pairs = [];

        foreach ($pairWeights as $key => $weight) {
            if ($weight < $minShared) {
                continue;
            }

            [$a, $b] = explode("\x1f", (string) $key, 2);
            $pairs[(string) $key] = ['a' => $a, 'b' => $b, 'weight' => $weight];
        }

        if (count($pairs) > $cap) {
            return null;
        }

        $union = new UnionFind;
        $partners = [];
        $repeats = [];

        foreach ($pairs as $pair) {
            $union->add($pair['a']);
            $union->add($pair['b']);
            $union->union($pair['a'], $pair['b']);
            $partners[$pair['a']] = ($partners[$pair['a']] ?? 0) + 1;
            $partners[$pair['b']] = ($partners[$pair['b']] ?? 0) + 1;

            if ($pair['weight'] >= 2) {
                $repeats[$pair['a']] = ($repeats[$pair['a']] ?? 0) + 1;
                $repeats[$pair['b']] = ($repeats[$pair['b']] ?? 0) + 1;
            }
        }

        return [
            'pairs' => $pairs,
            'shared' => $shared,
            'partners' => $partners,
            'repeats' => $repeats,
            'groups' => array_values($union->groups()),
        ];
    }

    /**
     * @param  list<string>  $members
     * @param  array{pairs: array<string, array{a: string, b: string, weight: int}>, shared: array<string, int>, partners: array<string, int>, repeats: array<string, int>, groups: list<list<string>>}  $scan
     */
    private function summary(string $id, array $members, array $scan): SharedGroup
    {
        $membership = array_fill_keys($members, true);
        $edgeCount = 0;
        $totalWeight = 0;
        $maxWeight = 0;

        foreach ($scan['pairs'] as $pair) {
            if (! isset($membership[$pair['a']])) {
                continue;
            }

            $edgeCount++;
            $totalWeight += $pair['weight'];
            $maxWeight = max($maxWeight, $pair['weight']);
        }

        return new SharedGroup(
            id: $id,
            size: count($members),
            edgeCount: $edgeCount,
            totalWeight: $totalWeight,
            maxWeight: $maxWeight,
            members: $this->members($members, $scan, $this->config->sharedGroupMembers()),
        );
    }

    /**
     * @param  list<string>  $members
     * @param  array{pairs: array<string, array{a: string, b: string, weight: int}>, shared: array<string, int>, partners: array<string, int>, repeats: array<string, int>, groups: list<list<string>>}  $scan
     * @return list<SharedNode>
     */
    private function members(array $members, array $scan, int $limit): array
    {
        $sorted = $members;
        usort($sorted, static fn (string $a, string $b): int => [
            $scan['shared'][$b] ?? 0,
            $a,
        ] <=> [
            $scan['shared'][$a] ?? 0,
            $b,
        ]);

        $nodes = [];

        foreach (array_slice($sorted, 0, max(1, $limit)) as $id) {
            $nodes[] = new SharedNode(
                id: $id,
                sharedCount: $scan['shared'][$id] ?? 0,
                partnerCount: $scan['partners'][$id] ?? 0,
                repeatPartnerCount: $scan['repeats'][$id] ?? 0,
            );
        }

        return $nodes;
    }

    /**
     * @param  list<string>  $members
     * @param  array{pairs: array<string, array{a: string, b: string, weight: int}>, shared: array<string, int>, partners: array<string, int>, repeats: array<string, int>, groups: list<list<string>>}  $scan
     * @param  array<string, bool>  $allowed
     * @return list<SharedEdge>
     */
    private function edgesFor(array $members, array $scan, array $allowed): array
    {
        $edges = [];

        foreach ($scan['pairs'] as $pair) {
            if (! isset($allowed[$pair['a']]) || ! isset($allowed[$pair['b']])) {
                continue;
            }

            $edges[] = new SharedEdge($pair['a'], $pair['b'], $pair['weight']);
        }

        usort($edges, static fn (SharedEdge $a, SharedEdge $b): int => [
            $b->weight,
            $a->a,
            $a->b,
        ] <=> [
            $a->weight,
            $b->a,
            $b->b,
        ]);

        return array_slice($edges, 0, $this->config->sharedGroupEdges());
    }

    private function occurredKey(): ?string
    {
        $configured = $this->graph->stringOption('occurred_key') ?? 'created_at';
        $table = $this->table();

        if ($table === null) {
            return null;
        }

        return Schema::hasColumn($table, $configured) ? $configured : null;
    }

    private function windowDays(): ?int
    {
        $days = $this->graph->option('window_days');

        return is_int($days) && $days > 0 ? $days : null;
    }

    /**
     * @param  array{pairs: array<string, array{a: string, b: string, weight: int}>, shared: array<string, int>, partners: array<string, int>, repeats: array<string, int>, groups: list<list<string>>}  $scan
     */
    private function groupFor(string $node, array $scan): ?string
    {
        foreach ($scan['groups'] as $members) {
            if (in_array($node, $members, true)) {
                return $this->canonical($members);
            }
        }

        return null;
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
