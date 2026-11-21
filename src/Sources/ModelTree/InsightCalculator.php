<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources\ModelTree;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Data\GraphInsights;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;
use SolutionForest\FilamentNetworkExplorer\Support\SqlDialect;

/**
 * Computes the cached referral insights from the per-node aggregates.
 *
 * Every query is an aggregate; nothing walks the referral tree at request
 * time. Bursts use a window function instead of a PHP streaming loop so the
 * calculation stays flat in memory.
 */
final readonly class InsightCalculator
{
    public function __construct(
        private NetworkExplorerConfig $config,
        private SqlDialect $dialect,
    ) {}

    public function compute(string $graph): GraphInsights
    {
        $tables = $this->config->tables();
        $nodes = $tables->graphNodes;
        $networks = $tables->graphNetworks;

        if (! Schema::hasTable($nodes)) {
            return new GraphInsights(computedAt: $this->now());
        }

        $total = $this->count($nodes, $graph);

        if ($total === 0) {
            return new GraphInsights(computedAt: $this->now());
        }

        $networkTotal = Schema::hasTable($networks) ? $this->count($networks, $graph) : 0;
        $selfReferrals = $this->count($nodes, $graph, 'self_referral');
        $sharedEntity = $this->count($nodes, $graph, 'on_shared_entity');
        $limit = $this->config->insightLimit();

        return new GraphInsights(
            topReferrers: $this->topReferrers($nodes, $graph, $limit),
            biggestNetworks: $this->biggestNetworks($networks, $graph, $limit),
            bursts: $this->bursts($nodes, $graph, $limit),
            signupToReferral: $this->signupToReferral($nodes, $graph),
            totalNodes: $total,
            totalNetworks: $networkTotal,
            selfReferrals: $selfReferrals,
            sharedEntityNodes: $sharedEntity,
            selfReferralRate: round($selfReferrals / $total, 4),
            sharedEntityRate: round($sharedEntity / $total, 4),
            burstWindowHours: $this->config->burstWindowHours(),
            computedAt: $this->now(),
        );
    }

    private function count(string $table, string $graph, ?string $where = null): int
    {
        $query = DB::table($table)->where('graph', $graph);

        if ($where !== null) {
            $query->where($where, true);
        }

        return $query->count();
    }

    /**
     * @return list<array{id: string, direct: int, downstream: int}>
     */
    private function topReferrers(string $table, string $graph, int $limit): array
    {
        $rows = DB::table($table)
            ->select('node_id', 'direct_count', 'downstream_count')
            ->where('graph', $graph)
            ->where('direct_count', '>', 0)
            ->orderByDesc('direct_count')
            ->orderByDesc('downstream_count')
            ->orderBy('node_id')
            ->limit($limit)
            ->get();

        $referrers = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'node_id');

            if ($id === '') {
                continue;
            }

            $referrers[] = [
                'id' => $id,
                'direct' => Row::int($data, 'direct_count'),
                'downstream' => Row::int($data, 'downstream_count'),
            ];
        }

        return $referrers;
    }

    /**
     * @return list<array{id: string, size: int, root: string|null}>
     */
    private function biggestNetworks(string $table, string $graph, int $limit): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->select('network_id', 'size', 'root_id')
            ->where('graph', $graph)
            ->orderByDesc('size')
            ->orderBy('network_id')
            ->limit($limit)
            ->get();

        $networks = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'network_id');

            if ($id === '') {
                continue;
            }

            $root = Row::string($data, 'root_id');

            $networks[] = [
                'id' => $id,
                'size' => Row::int($data, 'size'),
                'root' => $root === '' ? null : $root,
            ];
        }

        return $networks;
    }

    /**
     * Referrers whose invitees cluster inside the burst window.
     *
     * @return list<array{id: string, count: int}>
     */
    private function bursts(string $table, string $graph, int $limit): array
    {
        $window = $this->config->burstWindowHours() * 3600;
        $minimum = $this->config->burstMinSignups();
        $epoch = $this->dialect->epoch('occurred_at');

        $rows = DB::select(
            "SELECT parent_id, MAX(window_count) AS max_count
             FROM (
                 SELECT parent_id,
                        COUNT(*) OVER (
                            PARTITION BY parent_id
                            ORDER BY {$epoch}
                            RANGE BETWEEN CURRENT ROW AND {$window} FOLLOWING
                        ) AS window_count
                 FROM {$table}
                 WHERE graph = ?
                   AND parent_id IS NOT NULL
                   AND occurred_at IS NOT NULL
                   AND parent_id <> node_id
             ) AS bursts
             GROUP BY parent_id
             HAVING MAX(window_count) >= ?
             ORDER BY max_count DESC, parent_id
             LIMIT ?",
            [$graph, $minimum, $limit],
        );

        $bursts = [];

        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }

            $data = Row::toArray($row);
            $id = Row::string($data, 'parent_id');

            if ($id === '') {
                continue;
            }

            $bursts[] = ['id' => $id, 'count' => Row::int($data, 'max_count')];
        }

        return $bursts;
    }

    /**
     * @return array{count: int, average_seconds: float|null}|null
     */
    private function signupToReferral(string $table, string $graph): ?array
    {
        $seconds = $this->dialect->secondsBetween('child.occurred_at', 'parent.occurred_at');

        $rows = DB::select(
            "SELECT COUNT(*) AS total, AVG({$seconds}) AS average_seconds
             FROM {$table} AS child
             JOIN {$table} AS parent ON parent.node_id = child.parent_id AND parent.graph = child.graph
             WHERE child.graph = ?
               AND parent.graph = ?
               AND child.occurred_at IS NOT NULL
               AND parent.occurred_at IS NOT NULL
               AND child.parent_id <> child.node_id",
            [$graph, $graph],
        );

        $row = $rows[0] ?? null;

        if (! is_object($row)) {
            return null;
        }

        $data = Row::toArray($row);
        $count = Row::int($data, 'total');

        if ($count === 0) {
            return null;
        }

        return [
            'count' => $count,
            'average_seconds' => Row::float($data, 'average_seconds'),
        ];
    }

    private function now(): string
    {
        return now()->toIso8601String();
    }
}
