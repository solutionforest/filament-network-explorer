<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\SharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\SharedEdge;
use SolutionForest\FilamentNetworkExplorer\Data\SharedGroup;
use SolutionForest\FilamentNetworkExplorer\Data\SharedInsights;
use SolutionForest\FilamentNetworkExplorer\Data\SharedNode;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Sources\Shared\SharedRebuilder;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Serves a `shared` graph built from an application's pivot table.
 *
 * A rebuild ([`network-graph:rebuild`]) writes the pruned pair list, per-node
 * counts and connected groups. Requests read those aggregates and open one
 * bounded group; the whole pair list is never sent.
 */
final class PivotSharedGraphSource implements GraphSource, SharedGraphSource
{
    private const GROUP_LIMIT = 100;

    public function __construct(
        private readonly GraphDefinition $graph,
        private readonly NetworkExplorerConfig $config,
        private readonly SharedRebuilder $builder,
        private readonly GraphRevision $revisions,
    ) {}

    public function revision(GraphDefinition $graph): string
    {
        $tables = $this->config->tables();

        return $this->revisions->forGraph(
            $graph->name,
            $tables->graphPairs,
            $tables->graphSharedNodes,
            $tables->graphSharedGroups,
            $tables->graphInsights,
        );
    }

    public function rebuild(GraphDefinition $graph, bool $full = false): GraphRebuildResult
    {
        return $this->builder->rebuild($graph, $full);
    }

    public function groups(GraphScope $scope): array
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphSharedGroups) || ! $this->config->hasTable($tables->graphSharedNodes)) {
            return [];
        }

        $limit = max(1, min($scope->limit > 0 ? $scope->limit : self::GROUP_LIMIT, self::GROUP_LIMIT));

        $rows = DB::table($tables->graphSharedGroups)
            ->select('group_id', 'size', 'edge_count', 'total_weight', 'max_weight')
            ->where('graph', $this->graph->name)
            ->orderByDesc('size')
            ->orderByDesc('total_weight')
            ->orderBy('group_id')
            ->limit($limit)
            ->get();

        $summaries = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'group_id');

            if ($id === '') {
                continue;
            }

            $summaries[] = $data;
        }

        // One query for every group's member chips instead of one per group:
        // the previous shape issued up to 100 extra queries per overview.
        $groupIds = array_values(array_filter(
            array_map(static fn (array $data): string => Row::string($data, 'group_id'), $summaries),
            static fn (string $id): bool => $id !== '',
        ));

        $members = $this->membersForGroups($groupIds, $this->config->sharedGroupMembers());
        $groups = [];

        foreach ($summaries as $data) {
            $id = Row::string($data, 'group_id');

            $groups[] = new SharedGroup(
                id: $id,
                size: Row::int($data, 'size'),
                edgeCount: Row::int($data, 'edge_count'),
                totalWeight: Row::int($data, 'total_weight'),
                maxWeight: Row::int($data, 'max_weight'),
                members: $members['g:'.$id] ?? [],
            );
        }

        return $groups;
    }

    public function group(string $groupId, GraphScope $scope): ?SharedGroup
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphSharedGroups) || ! $this->config->hasTable($tables->graphSharedNodes)) {
            return null;
        }

        $row = DB::table($tables->graphSharedGroups)
            ->where('graph', $this->graph->name)
            ->where('group_id', $groupId)
            ->first();

        if (! is_object($row)) {
            return null;
        }

        $data = Row::toArray($row);
        $memberLimit = max(1, min(
            $scope->limit > 0 ? $scope->limit : $this->config->maxNodesPerView(),
            $this->config->maxNodesPerView(),
        ));
        $members = $this->members($groupId, $memberLimit);
        $ids = array_map(static fn (SharedNode $node): string => $node->id, $members);

        return new SharedGroup(
            id: $groupId,
            size: Row::int($data, 'size'),
            edgeCount: Row::int($data, 'edge_count'),
            totalWeight: Row::int($data, 'total_weight'),
            maxWeight: Row::int($data, 'max_weight'),
            members: $members,
            edges: $this->edges($ids),
        );
    }

    public function insights(): SharedInsights
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphInsights)) {
            return new SharedInsights;
        }

        $row = DB::table($tables->graphInsights)
            ->where('graph', $this->graph->name)
            ->where('key', 'shared')
            ->first();

        if (! is_object($row)) {
            return new SharedInsights;
        }

        $value = Row::toArray($row)['value'] ?? null;
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? SharedInsights::fromArray($decoded) : new SharedInsights;
    }

    public function known(array $ids): array
    {
        $tables = $this->config->tables();

        if ($ids === [] || ! $this->config->hasTable($tables->graphSharedNodes)) {
            return [];
        }

        $known = [];

        foreach (array_chunk($ids, 400) as $slice) {
            $rows = DB::table($tables->graphSharedNodes)
                ->select('node_id')
                ->where('graph', $this->graph->name)
                ->whereIn('node_id', $slice)
                ->get();

            foreach ($rows as $row) {
                $id = Row::string(Row::toArray($row), 'node_id');

                if ($id !== '') {
                    $known[] = $id;
                }
            }
        }

        return $known;
    }

    /**
     * @return list<SharedNode>
     */
    /**
     * Member chips for many groups in one query, bounded per group.
     *
     * The scan is limited to `groups x members` rows that are actually kept,
     * but it reads the groups' stored members (already pruned to
     * `shared.max_group_size` by the rebuild).
     *
     * @param  list<string>  $groupIds
     * @return array<string, list<SharedNode>>
     */
    private function membersForGroups(array $groupIds, int $limit): array
    {
        $tables = $this->config->tables();
        $result = [];

        foreach (array_chunk($groupIds, 400) as $slice) {
            $rows = DB::table($tables->graphSharedNodes)
                ->select('node_id', 'shared_count', 'partner_count', 'repeat_partner_count', 'group_id')
                ->where('graph', $this->graph->name)
                ->whereIn('group_id', $slice)
                ->orderByDesc('shared_count')
                ->orderBy('node_id')
                ->get();

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $group = Row::string($data, 'group_id');
                $id = Row::string($data, 'node_id');

                if ($group === '' || $id === '' || count($result['g:'.$group] ?? []) >= $limit) {
                    continue;
                }

                $result['g:'.$group][] = new SharedNode(
                    id: $id,
                    sharedCount: Row::int($data, 'shared_count'),
                    partnerCount: Row::int($data, 'partner_count'),
                    repeatPartnerCount: Row::int($data, 'repeat_partner_count'),
                    groupId: $group,
                );
            }
        }

        return $result;
    }

    /**
     * @return list<SharedNode>
     */
    private function members(string $groupId, int $limit): array
    {
        $rows = DB::table($this->config->tables()->graphSharedNodes)
            ->select('node_id', 'shared_count', 'partner_count', 'repeat_partner_count', 'group_id')
            ->where('graph', $this->graph->name)
            ->where('group_id', $groupId)
            ->orderByDesc('shared_count')
            ->orderBy('node_id')
            ->limit(max(1, $limit))
            ->get();

        $members = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'node_id');

            if ($id === '') {
                continue;
            }

            $group = Row::string($data, 'group_id');

            $members[] = new SharedNode(
                id: $id,
                sharedCount: Row::int($data, 'shared_count'),
                partnerCount: Row::int($data, 'partner_count'),
                repeatPartnerCount: Row::int($data, 'repeat_partner_count'),
                groupId: $group === '' ? null : $group,
            );
        }

        return $members;
    }

    /**
     * @param  list<string>  $ids
     * @return list<SharedEdge>
     */
    private function edges(array $ids): array
    {
        if (count($ids) < 2) {
            return [];
        }

        $budget = $this->config->sharedGroupEdges();
        $edges = [];
        $idSet = array_fill_keys($ids, true);

        foreach (array_chunk($ids, 400) as $slice) {
            if (count($edges) >= $budget) {
                break;
            }

            // Filter both ends in SQL so the LIMIT only spends the budget on
            // edges inside the group, not on pairs that leave it.
            $rows = DB::table($this->config->tables()->graphPairs)
                ->select('node_a', 'node_b', 'weight')
                ->where('graph', $this->graph->name)
                ->whereIn('node_a', $slice)
                ->when(count($ids) <= 2000, static fn ($query) => $query->whereIn('node_b', $ids))
                ->orderByDesc('weight')
                ->orderBy('node_a')
                ->orderBy('node_b')
                ->limit($budget)
                ->get();

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $a = Row::string($data, 'node_a');
                $b = Row::string($data, 'node_b');

                if ($a === '' || $b === '' || ! isset($idSet[$b])) {
                    continue;
                }

                if (count($edges) >= $budget) {
                    break;
                }

                $edges[] = new SharedEdge($a, $b, Row::int($data, 'weight'));
            }
        }

        return $edges;
    }
}
