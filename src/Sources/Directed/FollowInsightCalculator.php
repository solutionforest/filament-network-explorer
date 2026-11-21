<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources\Directed;

use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Data\FollowInsights;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\ReadModelTables;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Computes the cached following insights from the directed read model.
 *
 * Every query is an aggregate. Follow rings are found on the mutual-only
 * subgraph, which is much smaller than the full edge table, and the union-find
 * is fed in chunks so memory does not depend on the number of edges.
 */
final readonly class FollowInsightCalculator
{
    public function __construct(private NetworkExplorerConfig $config) {}

    public function compute(string $graph): FollowInsights
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphDirectedNodes) || ! $this->config->hasTable($tables->graphEdges)) {
            return new FollowInsights(computedAt: $this->now());
        }

        $nodes = $this->count($tables->graphDirectedNodes, $graph);
        $edges = $this->count($tables->graphEdges, $graph);

        if ($nodes === 0 && $edges === 0) {
            return new FollowInsights(computedAt: $this->now());
        }

        $limit = $this->config->insightLimit();
        $mutual = $this->mutualCount($tables, $graph);

        return new FollowInsights(
            mostFollowed: $this->mostFollowed($tables, $graph, $limit),
            fastestGrowing: $this->fastestGrowing($tables, $graph, $limit),
            spamLike: $this->spamLike($tables, $graph, $limit),
            followRings: $this->followRings($tables, $graph, $limit),
            totalNodes: $nodes,
            totalEdges: $edges,
            mutualEdges: $mutual,
            totalCommunities: $this->config->hasTable($tables->graphCommunities)
                ? $this->count($tables->graphCommunities, $graph)
                : 0,
            growthWindowDays: $this->config->followGrowthWindowDays(),
            computedAt: $this->now(),
        );
    }

    private function count(string $table, string $graph): int
    {
        return DB::table($table)->where('graph', $graph)->count();
    }

    private function mutualCount(ReadModelTables $tables, string $graph): int
    {
        return DB::table($tables->graphEdges)
            ->where('graph', $graph)
            ->whereRaw('mutual = TRUE')
            ->whereColumn('from_id', '<', 'to_id')
            ->count();
    }

    /**
     * @return list<array{id: string, count: int}>
     */
    private function mostFollowed(ReadModelTables $tables, string $graph, int $limit): array
    {
        $rows = DB::table($tables->graphDirectedNodes)
            ->select('node_id', 'in_degree')
            ->where('graph', $graph)
            ->where('in_degree', '>', 0)
            ->orderByDesc('in_degree')
            ->orderBy('node_id')
            ->limit($limit)
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'node_id');

            if ($id !== '') {
                $entries[] = ['id' => $id, 'count' => Row::int($data, 'in_degree')];
            }
        }

        return $entries;
    }

    /**
     * @return list<array{id: string, gained: int}>
     */
    private function fastestGrowing(ReadModelTables $tables, string $graph, int $limit): array
    {
        $since = now()->subDays($this->config->followGrowthWindowDays())->toDateTimeString();

        $rows = DB::table($tables->graphEdges)
            ->select('to_id')
            ->selectRaw('COUNT(*) AS gained')
            ->where('graph', $graph)
            ->where('occurred_at', '>=', $since)
            ->groupBy('to_id')
            ->orderByDesc('gained')
            ->orderBy('to_id')
            ->limit($limit)
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'to_id');

            if ($id !== '') {
                $entries[] = ['id' => $id, 'gained' => Row::int($data, 'gained')];
            }
        }

        return $entries;
    }

    /**
     * The follow-back rate as basis points.
     *
     * Binding a float parameter breaks PostgreSQL (`integer * '0.1'`), so the
     * comparison is done in integers: 0.1 becomes 1000 bp.
     */
    private function basisPoints(): int
    {
        return (int) round($this->config->followSpamMaxFollowBackRate() * 10000);
    }

    /**
     * Accounts that follow many and get few follow-backs.
     *
     * @return list<array{id: string, following: int, mutual: int, non_mutual: int, follow_back_rate: float}>
     */
    private function spamLike(ReadModelTables $tables, string $graph, int $limit): array
    {
        $rows = DB::table($tables->graphDirectedNodes)
            ->select('node_id', 'out_degree', 'mutual_count')
            ->where('graph', $graph)
            ->where('out_degree', '>=', $this->config->followSpamMinFollowing())
            ->whereRaw('mutual_count * 10000 <= out_degree * ?', [$this->basisPoints()])
            ->orderByRaw('(out_degree - mutual_count) DESC')
            ->orderBy('node_id')
            ->limit($limit)
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'node_id');
            $following = Row::int($data, 'out_degree');
            $mutual = Row::int($data, 'mutual_count');

            if ($id === '' || $following === 0) {
                continue;
            }

            $entries[] = [
                'id' => $id,
                'following' => $following,
                'mutual' => $mutual,
                'non_mutual' => max(0, $following - $mutual),
                'follow_back_rate' => round($mutual / $following, 4),
            ];
        }

        return $entries;
    }

    /**
     * Small groups where everyone follows everyone (follow farms).
     *
     * @return list<array{size: int, members: list<string>}>
     */
    private function followRings(ReadModelTables $tables, string $graph, int $limit): array
    {
        $maxSize = $this->config->followMaxRingSize();
        $sets = new UnionFind;
        $pairs = [];

        DB::table($tables->graphEdges)
            ->select('from_id', 'to_id')
            ->where('graph', $graph)
            ->whereRaw('mutual = TRUE')
            ->whereColumn('from_id', '<', 'to_id')
            ->orderBy('from_id')
            ->orderBy('to_id')
            ->chunk(5000, function ($rows) use ($sets, &$pairs): void {
                foreach ($rows as $row) {
                    $data = Row::toArray($row);
                    $from = Row::string($data, 'from_id');
                    $to = Row::string($data, 'to_id');

                    if ($from === '' || $to === '') {
                        continue;
                    }

                    $sets->union($from, $to);
                    $pairs[] = [$from, $to];
                }
            });

        $edgeCounts = [];

        foreach ($pairs as $pair) {
            $root = $sets->find($pair[0]);
            $edgeCounts[$root] = ($edgeCounts[$root] ?? 0) + 1;
        }

        $rings = [];

        foreach ($sets->groups() as $root => $members) {
            $size = count($members);

            if ($size < 3 || $size > $maxSize) {
                continue;
            }

            $possible = (int) ($size * ($size - 1) / 2);

            if (($edgeCounts[$root] ?? 0) !== $possible) {
                continue;
            }

            sort($members);
            $rings[] = ['size' => $size, 'members' => $members];
        }

        usort($rings, static function (array $left, array $right): int {
            return $right['size'] <=> $left['size']
                ?: strcmp($left['members'][0], $right['members'][0]);
        });

        return array_slice($rings, 0, $limit);
    }

    private function now(): string
    {
        return now()->toIso8601String();
    }
}
