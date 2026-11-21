<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources\Directed;

use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Support\GraphTableSweeper;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\ReadModelTables;
use SolutionForest\FilamentNetworkExplorer\Support\Row;
use SolutionForest\FilamentNetworkExplorer\Support\SqlDialect;
use Throwable;

/**
 * Builds the read model for a `directed` graph from a pivot table.
 *
 * The rebuild streams the pivot in chunks, stores one edge per row, marks the
 * reciprocal edges, aggregates in/out/mutual degree in SQL and assigns
 * connected communities with a union-find fed by chunked reads. Requests never
 * walk the graph: the explorer reads these aggregates and only expands a
 * bounded ego network.
 */
final class DirectedRebuilder
{
    private const MUTUAL = 'network_graph_follow_mutual';

    private const DEGREE = 'network_graph_follow_degree';

    private const COMMUNITY = 'network_graph_follow_community';

    public function __construct(
        private readonly NetworkExplorerConfig $config,
        private readonly FollowInsightCalculator $insights,
        private readonly SqlDialect $dialect,
        private readonly GraphTableSweeper $sweeper,
    ) {}

    public function rebuild(GraphDefinition $graph, bool $full = false): GraphRebuildResult
    {
        $tables = $this->config->tables();

        if (! $this->isRunnable($graph, $tables)) {
            return new GraphRebuildResult(graph: $graph->name, revision: '');
        }

        $this->clear($graph->name, $tables);
        $this->loadEdges($graph);
        $this->markMutual($graph->name, $tables->graphEdges);
        $this->computeDegrees($graph->name, $tables);
        $this->assignCommunities($graph->name, $tables);
        $this->writeCommunities($graph->name, $tables);
        $this->writeInsights($graph->name, $tables);

        return new GraphRebuildResult(
            graph: $graph->name,
            revision: '',
            nodes: $this->count($tables->graphDirectedNodes, $graph->name),
            edges: $this->count($tables->graphEdges, $graph->name),
        );
    }

    private function isRunnable(GraphDefinition $graph, ReadModelTables $tables): bool
    {
        if ($graph->pivotTable === null || $graph->pivotFrom === null || $graph->pivotTo === null) {
            return false;
        }

        if (! $this->config->hasTable($graph->pivotTable)) {
            return false;
        }

        return $this->config->hasTable($tables->graphEdges)
            && $this->config->hasTable($tables->graphDirectedNodes)
            && $this->config->hasTable($tables->graphCommunities);
    }

    private function clear(string $graph, ReadModelTables $tables): void
    {
        $this->sweeper->clear($tables->graphEdges, $graph);
        $this->sweeper->clear($tables->graphDirectedNodes, $graph);
        $this->sweeper->clear($tables->graphCommunities, $graph);

        if ($this->config->hasTable($tables->graphInsights)) {
            DB::table($tables->graphInsights)->where('graph', $graph)->where('key', 'follows')->delete();
        }
    }

    private function loadEdges(GraphDefinition $graph): void
    {
        $table = $this->config->tables()->graphEdges;
        $occurredKey = $this->occurredKey($graph);
        $hasId = Schema::hasColumn((string) $graph->pivotTable, 'id');
        $columns = array_values(array_filter([
            $graph->pivotFrom,
            $graph->pivotTo,
            $occurredKey,
            $hasId ? 'id' : null,
        ]));
        $chunk = $this->config->rebuildChunk();
        $now = now();
        $pending = 0;

        $insert = function (Collection $rows) use ($graph, $table, $occurredKey, $now, &$pending): void {
            $buffer = [];

            foreach ($rows as $row) {
                if (! is_object($row)) {
                    continue;
                }

                $data = Row::toArray($row);
                $from = $this->idValue($data[(string) $graph->pivotFrom] ?? null);
                $to = $this->idValue($data[(string) $graph->pivotTo] ?? null);

                if ($from === '' || $to === '' || $from === $to) {
                    continue;
                }

                $buffer[] = [
                    'graph' => $graph->name,
                    'from_id' => $from,
                    'to_id' => $to,
                    'mutual' => false,
                    'occurred_at' => $this->timestamp($occurredKey === null ? null : ($data[$occurredKey] ?? null)),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($buffer === []) {
                return;
            }

            DB::table($table)->insertOrIgnore($buffer);
            $pending += count($buffer);

            if ($pending >= 100_000) {
                DB::commit();
                DB::beginTransaction();
                $pending = 0;
            }
        };

        // One transaction per 100k rows instead of one autocommit per 1k row
        // statement: on MySQL the fsync dominates the load.
        DB::beginTransaction();

        try {
            $pivot = DB::table((string) $graph->pivotTable)->select($columns);

            if ($hasId) {
                // Keyset pagination; offset pagination is quadratic on large pivots.
                $pivot->chunkById($chunk, $insert);
            } else {
                $pivot->orderBy((string) $graph->pivotFrom)
                    ->orderBy((string) $graph->pivotTo)
                    ->chunk($chunk, $insert);
            }

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    private function occurredKey(GraphDefinition $graph): ?string
    {
        $configured = $graph->stringOption('occurred_key') ?? 'created_at';

        return Schema::hasColumn((string) $graph->pivotTable, $configured) ? $configured : null;
    }

    private function markMutual(string $graph, string $edges): void
    {
        $this->dropTemporary(self::MUTUAL);

        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::MUTUAL.' (from_id VARCHAR(191) NOT NULL, to_id VARCHAR(191) NOT NULL)'));
        DB::statement('CREATE INDEX '.self::MUTUAL.'_pair ON '.self::MUTUAL.' (from_id, to_id)');

        foreach (['<', '>'] as $operator) {
            DB::insert(
                'INSERT INTO '.self::MUTUAL.' (from_id, to_id)
                 SELECT e.from_id, e.to_id FROM '.$edges.' e
                 JOIN '.$edges.' r ON r.graph = e.graph AND r.from_id = e.to_id AND r.to_id = e.from_id
                 WHERE e.graph = ? AND e.from_id '.$operator.' e.to_id',
                [$graph],
            );
        }

        DB::update(
            'UPDATE '.$edges.' SET mutual = TRUE
             WHERE graph = ?
               AND EXISTS (SELECT 1 FROM '.self::MUTUAL.' m WHERE m.from_id = '.$edges.'.from_id AND m.to_id = '.$edges.'.to_id)',
            [$graph],
        );

        $this->dropTemporary(self::MUTUAL);
    }

    private function computeDegrees(string $graph, ReadModelTables $tables): void
    {
        $this->dropTemporary(self::DEGREE);

        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::DEGREE.' (node_id VARCHAR(191) NOT NULL, in_degree INTEGER NOT NULL, out_degree INTEGER NOT NULL, mutual_count INTEGER NOT NULL)'));
        DB::statement('CREATE INDEX '.self::DEGREE.'_node ON '.self::DEGREE.' (node_id)');

        DB::insert(
            'INSERT INTO '.self::DEGREE.' (node_id, in_degree, out_degree, mutual_count)
             SELECT from_id, 0, COUNT(*), 0 FROM '.$tables->graphEdges.' WHERE graph = ? GROUP BY from_id',
            [$graph],
        );

        DB::insert(
            'INSERT INTO '.self::DEGREE.' (node_id, in_degree, out_degree, mutual_count)
             SELECT to_id, COUNT(*), 0, 0 FROM '.$tables->graphEdges.' WHERE graph = ? GROUP BY to_id',
            [$graph],
        );

        DB::insert(
            'INSERT INTO '.self::DEGREE.' (node_id, in_degree, out_degree, mutual_count)
             SELECT from_id, 0, 0, SUM(CASE WHEN mutual THEN 1 ELSE 0 END)
             FROM '.$tables->graphEdges.' WHERE graph = ? GROUP BY from_id',
            [$graph],
        );

        DB::insert(
            'INSERT INTO '.$tables->graphDirectedNodes.' (graph, node_id, in_degree, out_degree, mutual_count, created_at, updated_at)
             SELECT ?, node_id, SUM(in_degree), SUM(out_degree), SUM(mutual_count), ?, ?
             FROM '.self::DEGREE.' GROUP BY node_id',
            [$graph, now()->toDateTimeString(), now()->toDateTimeString()],
        );

        $this->dropTemporary(self::DEGREE);
    }

    private function assignCommunities(string $graph, ReadModelTables $tables): void
    {
        $sets = new UnionFind;

        DB::table($tables->graphEdges)
            ->select('id', 'from_id', 'to_id')
            ->where('graph', $graph)
            ->chunkById(5000, function ($rows) use ($sets): void {
                foreach ($rows as $row) {
                    $data = Row::toArray($row);
                    $from = Row::string($data, 'from_id');
                    $to = Row::string($data, 'to_id');

                    if ($from === '' || $to === '') {
                        continue;
                    }

                    $sets->union($from, $to);
                }
            });

        $this->dropTemporary(self::COMMUNITY);

        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::COMMUNITY.' (node_id VARCHAR(191) NOT NULL, community_id VARCHAR(191) NOT NULL)'));
        DB::statement('CREATE INDEX '.self::COMMUNITY.'_node ON '.self::COMMUNITY.' (node_id)');

        foreach ($sets->groups() as $members) {
            sort($members);
            $communityId = $members[0] ?? null;

            if ($communityId === null) {
                continue;
            }

            foreach (array_chunk($members, 400) as $slice) {
                $buffer = [];

                foreach ($slice as $member) {
                    $buffer[] = ['node_id' => $member, 'community_id' => $communityId];
                }

                DB::table(self::COMMUNITY)->insert($buffer);
            }
        }

        DB::update(
            'UPDATE '.$tables->graphDirectedNodes.' SET community_id = (
                 SELECT c.community_id FROM '.self::COMMUNITY.' c WHERE c.node_id = '.$tables->graphDirectedNodes.'.node_id
             )
             WHERE graph = ?',
            [$graph],
        );

        $this->dropTemporary(self::COMMUNITY);
    }

    private function writeCommunities(string $graph, ReadModelTables $tables): void
    {
        $rows = DB::select(
            'SELECT community_id,
                    COUNT(*) AS size,
                    SUM(out_degree) AS edge_count,
                    SUM(mutual_count) AS mutual_endpoints,
                    MAX(in_degree) AS max_in_degree
             FROM '.$tables->graphDirectedNodes.'
             WHERE graph = ? AND community_id IS NOT NULL
             GROUP BY community_id
             ORDER BY community_id',
            [$graph],
        );

        $buffer = [];

        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }

            $data = Row::toArray($row);
            $communityId = Row::string($data, 'community_id');

            if ($communityId === '') {
                continue;
            }

            $buffer[] = [
                'graph' => $graph,
                'community_id' => $communityId,
                'size' => Row::int($data, 'size'),
                'edge_count' => Row::int($data, 'edge_count'),
                'mutual_edge_count' => intdiv(Row::int($data, 'mutual_endpoints'), 2),
                'max_in_degree' => Row::int($data, 'max_in_degree'),
                'computed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($buffer !== []) {
            DB::table($tables->graphCommunities)->insert($buffer);
        }
    }

    private function writeInsights(string $graph, ReadModelTables $tables): void
    {
        if (! $this->config->hasTable($tables->graphInsights)) {
            return;
        }

        $insights = $this->insights->compute($graph);

        DB::table($tables->graphInsights)->updateOrInsert(
            ['graph' => $graph, 'key' => 'follows'],
            [
                'value' => json_encode($insights->toArray(), JSON_THROW_ON_ERROR),
                'computed_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function count(string $table, string $graph): int
    {
        return DB::table($table)->where('graph', $graph)->count();
    }

    private function idValue(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        return is_int($value) ? (string) $value : '';
    }

    private function timestamp(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function dropTemporary(string $table): void
    {
        try {
            DB::statement('DROP TABLE IF EXISTS '.$table);
        } catch (Throwable) {
            // A connection without the temporary table is fine.
        }
    }
}
