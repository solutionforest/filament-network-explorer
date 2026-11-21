<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources\Shared;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Data\SharedInsights;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\ReadModelTables;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Computes the cached insights for a `shared` graph from its read model.
 *
 * Every query is an aggregate over the pruned pair list. The overlap insight
 * only checks the top players by activity, so it never scans another graph in
 * full.
 */
final readonly class SharedInsightCalculator
{
    private const OVERLAP_SAMPLE = 500;

    public function __construct(
        private NetworkExplorerConfig $config,
        private GraphManager $graphs,
    ) {}

    public function compute(GraphDefinition $graph): SharedInsights
    {
        $tables = $this->config->tables();

        if (! Schema::hasTable($tables->graphSharedNodes)
            || ! Schema::hasTable($tables->graphPairs)
            || ! Schema::hasTable($tables->graphSharedGroups)) {
            return new SharedInsights(computedAt: $this->now());
        }

        $nodes = $this->count($tables->graphSharedNodes, $graph->name);
        $pairs = $this->count($tables->graphPairs, $graph->name);

        if ($nodes === 0 && $pairs === 0) {
            return new SharedInsights(computedAt: $this->now());
        }

        $limit = $this->config->insightLimit();
        $window = $graph->option('window_days');

        return new SharedInsights(
            regularSquads: $this->regularSquads($tables, $graph->name, $limit),
            suspiciousPairs: $this->suspiciousPairs($tables, $graph, $limit),
            soloAccounts: $this->soloAccounts($tables, $graph, $limit),
            deviceOverlap: $this->overlap($tables, $graph),
            totalNodes: $nodes,
            totalPairs: $pairs,
            totalGroups: $this->count($tables->graphSharedGroups, $graph->name),
            minShared: max(1, $graph->minShared),
            windowDays: is_int($window) && $window > 0 ? $window : null,
            overlapGraph: $graph->stringOption('overlap_graph'),
            computedAt: $this->now(),
        );
    }

    private function count(string $table, string $graph): int
    {
        return DB::table($table)->where('graph', $graph)->count();
    }

    /**
     * Dense groups of a plausible squad size.
     *
     * @return list<array{id: string, size: int, density: float, average_weight: float, members: list<string>}>
     */
    private function regularSquads(ReadModelTables $tables, string $graph, int $limit): array
    {
        $min = $this->config->sharedMinSquadSize();
        $max = $this->config->sharedMaxSquadSize();
        $minDensity = $this->config->sharedSquadMinDensity();

        $rows = DB::table($tables->graphSharedGroups)
            ->select('group_id', 'size', 'edge_count', 'total_weight')
            ->where('graph', $graph)
            ->whereBetween('size', [$min, $max])
            ->orderByDesc('size')
            ->orderByDesc('edge_count')
            ->orderBy('group_id')
            ->limit(max(1, $limit * 5))
            ->get();

        $squads = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'group_id');
            $size = Row::int($data, 'size');

            if ($id === '' || $size < 2) {
                continue;
            }

            $possible = $size * ($size - 1) / 2;
            $edges = Row::int($data, 'edge_count');
            $density = round($edges / $possible, 4);

            if ($density < $minDensity) {
                continue;
            }

            $totalWeight = Row::int($data, 'total_weight');

            $squads[] = [
                'id' => $id,
                'size' => $size,
                'density' => $density,
                'average_weight' => $edges === 0 ? 0.0 : round($totalWeight / $edges, 2),
                'members' => $this->members($tables, $graph, $id, min($size, $max)),
            ];

            if (count($squads) >= $limit) {
                break;
            }
        }

        return $squads;
    }

    /**
     * Pairs that are almost always together and have few other partners.
     *
     * @return list<array{a: string, b: string, weight: int, partners_a: int, partners_b: int}>
     */
    private function suspiciousPairs(ReadModelTables $tables, GraphDefinition $graph, int $limit): array
    {
        $minShared = max($this->config->sharedSuspiciousMinShared(), $graph->minShared);
        $maxPartners = $this->config->sharedSuspiciousMaxPartners();

        $rows = DB::select(
            'SELECT p.node_a, p.node_b, p.weight,
                    na.partner_count AS partners_a,
                    nb.partner_count AS partners_b
             FROM '.$tables->graphPairs.' p
             JOIN '.$tables->graphSharedNodes.' na ON na.graph = p.graph AND na.node_id = p.node_a
             JOIN '.$tables->graphSharedNodes.' nb ON nb.graph = p.graph AND nb.node_id = p.node_b
             WHERE p.graph = ?
               AND p.weight >= ?
               AND na.partner_count <= ?
               AND nb.partner_count <= ?
             ORDER BY (na.partner_count + nb.partner_count) ASC, p.weight DESC, p.node_a, p.node_b
             LIMIT ?',
            [$graph->name, $minShared, $maxPartners, $maxPartners, $limit],
        );

        $pairs = [];

        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }

            $data = Row::toArray($row);
            $a = Row::string($data, 'node_a');
            $b = Row::string($data, 'node_b');

            if ($a === '' || $b === '') {
                continue;
            }

            $pairs[] = [
                'a' => $a,
                'b' => $b,
                'weight' => Row::int($data, 'weight'),
                'partners_a' => Row::int($data, 'partners_a'),
                'partners_b' => Row::int($data, 'partners_b'),
            ];
        }

        return $pairs;
    }

    /**
     * Accounts that only ever play with one other account.
     *
     * @return list<array{id: string, partner: string, shared: int}>
     */
    private function soloAccounts(ReadModelTables $tables, GraphDefinition $graph, int $limit): array
    {
        $rows = DB::select(
            'SELECT n.node_id, p.node_a, p.node_b, p.weight
             FROM '.$tables->graphSharedNodes.' n
             JOIN '.$tables->graphPairs.' p
               ON p.graph = n.graph AND (p.node_a = n.node_id OR p.node_b = n.node_id)
             WHERE n.graph = ?
               AND n.partner_count = 1
               AND p.weight >= ?
             ORDER BY p.weight DESC, n.node_id
             LIMIT ?',
            [$graph->name, max(1, $graph->minShared), $limit],
        );

        $solo = [];

        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }

            $data = Row::toArray($row);
            $id = Row::string($data, 'node_id');

            if ($id === '') {
                continue;
            }

            $a = Row::string($data, 'node_a');
            $b = Row::string($data, 'node_b');
            $partner = $a === $id ? $b : $a;

            if ($partner === '') {
                continue;
            }

            $solo[] = [
                'id' => $id,
                'partner' => $partner,
                'shared' => Row::int($data, 'weight'),
            ];
        }

        return $solo;
    }

    /**
     * @return array{count: int, rate: float, sample: list<string>}|null
     */
    private function overlap(ReadModelTables $tables, GraphDefinition $graph): ?array
    {
        $other = $graph->stringOption('overlap_graph');

        if ($other === null || $other === $graph->name) {
            return null;
        }

        $rows = DB::table($tables->graphSharedNodes)
            ->select('node_id')
            ->where('graph', $graph->name)
            ->where('partner_count', '>', 0)
            ->orderByDesc('shared_count')
            ->orderBy('node_id')
            ->limit(self::OVERLAP_SAMPLE)
            ->get();

        $ids = [];

        foreach ($rows as $row) {
            $id = Row::string(Row::toArray($row), 'node_id');

            if ($id !== '') {
                $ids[] = $id;
            }
        }

        if ($ids === []) {
            return ['count' => 0, 'rate' => 0.0, 'sample' => []];
        }

        $known = $this->graphs->sharedSource($other)->known($ids);
        $sample = array_slice($known, 0, $this->config->insightLimit());

        return [
            'count' => count($known),
            'rate' => round(count($known) / count($ids), 4),
            'sample' => $sample,
        ];
    }

    /**
     * @return list<string>
     */
    private function members(ReadModelTables $tables, string $graph, string $group, int $limit): array
    {
        $rows = DB::table($tables->graphSharedNodes)
            ->select('node_id')
            ->where('graph', $graph)
            ->where('group_id', $group)
            ->orderByDesc('shared_count')
            ->orderBy('node_id')
            ->limit(max(1, $limit))
            ->get();

        $members = [];

        foreach ($rows as $row) {
            $id = Row::string(Row::toArray($row), 'node_id');

            if ($id !== '') {
                $members[] = $id;
            }
        }

        return $members;
    }

    private function now(): string
    {
        return now()->toIso8601String();
    }
}
