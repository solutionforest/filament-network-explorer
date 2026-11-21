<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources\Shared;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Sources\Directed\UnionFind;
use SolutionForest\FilamentNetworkExplorer\Support\GraphTableSweeper;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\ReadModelTables;
use SolutionForest\FilamentNetworkExplorer\Support\Row;
use SolutionForest\FilamentNetworkExplorer\Support\SqlDialect;
use Throwable;

/**
 * Builds the read model for a `shared` graph from a pivot table.
 *
 * Pair generation is bounded: a shared thing (a match, a device) is paired at
 * most `shared.max_group_size` nodes, which caps the work per thing at
 * n(n-1)/2. Things above the cap are sampled in node-id order; the cap is
 * documented in `config/network-explorer.php` and `docs/guide/performance.md`.
 *
 * Raw pairs are streamed into a temporary table and aggregated in SQL, so PHP
 * memory does not grow with the number of pairs. The pruned pair list then
 * feeds per-node counts and the connected groups.
 */
final class SharedRebuilder
{
    private const PAIRS = 'network_graph_shared_pairs_tmp';

    private const DEGREE = 'network_graph_shared_degree_tmp';

    private const COUNTS = 'network_graph_shared_counts_tmp';

    private const GROUPS = 'network_graph_shared_groups_tmp';

    public function __construct(
        private readonly NetworkExplorerConfig $config,
        private readonly SharedInsightCalculator $insights,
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
        $this->loadPairs($graph);
        $this->writeNodes($graph, $tables);
        $this->assignGroups($graph, $tables);
        $this->writeGroups($graph, $tables);
        $this->writeInsights($graph, $tables);

        return new GraphRebuildResult(
            graph: $graph->name,
            revision: '',
            nodes: $this->count($tables->graphSharedNodes, $graph->name),
            edges: $this->count($tables->graphPairs, $graph->name),
        );
    }

    private function isRunnable(GraphDefinition $graph, ReadModelTables $tables): bool
    {
        if ($graph->pivotTable === null || $graph->nodeKey === null || $graph->viaKey === null) {
            return false;
        }

        if (! $this->config->hasTable($graph->pivotTable)) {
            return false;
        }

        return $this->config->hasTable($tables->graphPairs)
            && $this->config->hasTable($tables->graphSharedNodes)
            && $this->config->hasTable($tables->graphSharedGroups);
    }

    private function clear(string $graph, ReadModelTables $tables): void
    {
        $this->sweeper->clear($tables->graphPairs, $graph);
        $this->sweeper->clear($tables->graphSharedNodes, $graph);
        $this->sweeper->clear($tables->graphSharedGroups, $graph);

        if ($this->config->hasTable($tables->graphInsights)) {
            DB::table($tables->graphInsights)->where('graph', $graph)->where('key', 'shared')->delete();
        }
    }

    private function loadPairs(GraphDefinition $graph): void
    {
        $pairs = $this->config->tables()->graphPairs;
        $node = (string) $graph->nodeKey;
        $via = (string) $graph->viaKey;
        $occurredKey = $this->occurredKey($graph);
        $windowDays = $this->windowDays($graph);
        $maxGroup = $this->config->sharedMaxGroupSize();
        $chunk = $this->config->rebuildChunk();
        $now = now();
        $name = $graph->name;
        $minShared = max(1, $graph->minShared);

        $this->dropTemporary(self::PAIRS);
        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::PAIRS.' (node_a VARCHAR(191) NOT NULL, node_b VARCHAR(191) NOT NULL)'));

        $columns = array_values(array_filter([$node, $via, $occurredKey]));
        $query = DB::table((string) $graph->pivotTable)->select($columns);

        if ($windowDays !== null && $occurredKey !== null) {
            $query->where($occurredKey, '>=', now()->subDays($windowDays)->toDateTimeString());
        }

        $currentVia = null;
        /** @var list<string> $members */
        $members = [];
        /** @var array<string, true> $seen */
        $seen = [];

        $pending = 0;
        DB::beginTransaction();

        $flush = function () use (&$members, &$seen, &$pending): void {
            if (count($members) < 2) {
                $members = [];
                $seen = [];

                return;
            }

            sort($members);
            $buffer = [];
            $total = count($members);

            for ($i = 0; $i < $total; $i++) {
                for ($j = $i + 1; $j < $total; $j++) {
                    $buffer[] = [
                        'node_a' => $members[$i],
                        'node_b' => $members[$j],
                    ];
                }
            }

            $pairBatch = in_array($this->dialect->driver(), ['sqlite'], true) ? 400 : 5000;

            foreach (array_chunk($buffer, $pairBatch) as $slice) {
                DB::table(self::PAIRS)->insert($slice);
                $pending += count($slice);
            }

            if ($pending >= 100_000) {
                DB::commit();
                DB::beginTransaction();
                $pending = 0;
            }

            $members = [];
            $seen = [];
        };

        $query->orderBy($via)->orderBy($node)->chunk($chunk, function ($rows) use ($node, $via, $maxGroup, &$currentVia, &$members, &$seen, $flush): void {
            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $viaValue = $this->idValue($data[$via] ?? null);
                $nodeValue = $this->idValue($data[$node] ?? null);

                if ($viaValue === '' || $nodeValue === '') {
                    continue;
                }

                if ($viaValue !== $currentVia) {
                    $flush();
                    $currentVia = $viaValue;
                }

                if (isset($seen[$nodeValue])) {
                    continue;
                }

                if (count($members) >= $maxGroup) {
                    continue;
                }

                $seen[$nodeValue] = true;
                $members[] = $nodeValue;
            }
        });

        $flush();
        DB::commit();

        DB::statement('CREATE INDEX '.self::PAIRS.'_pair ON '.self::PAIRS.' (node_a, node_b)');

        DB::insert(
            'INSERT INTO '.$pairs.' (graph, node_a, node_b, weight, created_at, updated_at)
             SELECT ?, node_a, node_b, COUNT(*), ?, ?
             FROM '.self::PAIRS.'
             GROUP BY node_a, node_b
             HAVING COUNT(*) >= ?',
            [$name, $now->toDateTimeString(), $now->toDateTimeString(), $minShared],
        );

        $this->dropTemporary(self::PAIRS);
    }

    private function writeNodes(GraphDefinition $graph, ReadModelTables $tables): void
    {
        $name = $graph->name;
        $node = (string) $graph->nodeKey;
        $via = (string) $graph->viaKey;
        $occurredKey = $this->occurredKey($graph);
        $windowDays = $this->windowDays($graph);
        $now = now();

        $this->dropTemporary(self::DEGREE);
        $this->dropTemporary(self::COUNTS);

        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::DEGREE.' (node_id VARCHAR(191) NOT NULL, partner_count INTEGER NOT NULL, repeat_partner_count INTEGER NOT NULL)'));
        DB::statement('CREATE INDEX '.self::DEGREE.'_node ON '.self::DEGREE.' (node_id)');

        DB::insert(
            'INSERT INTO '.self::DEGREE.' (node_id, partner_count, repeat_partner_count)
             SELECT node_id, SUM(partner_count), SUM(repeat_partner_count) FROM (
                 SELECT node_a AS node_id, COUNT(*) AS partner_count,
                        SUM(CASE WHEN weight > 1 THEN 1 ELSE 0 END) AS repeat_partner_count
                 FROM '.$tables->graphPairs.' WHERE graph = ? GROUP BY node_a
                 UNION ALL
                 SELECT node_b AS node_id, COUNT(*) AS partner_count,
                        SUM(CASE WHEN weight > 1 THEN 1 ELSE 0 END) AS repeat_partner_count
                 FROM '.$tables->graphPairs.' WHERE graph = ? GROUP BY node_b
             ) AS combined
             GROUP BY node_id',
            [$name, $name],
        );

        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::COUNTS.' (node_id VARCHAR(191) NOT NULL, shared_count INTEGER NOT NULL)'));
        DB::statement('CREATE INDEX '.self::COUNTS.'_node ON '.self::COUNTS.' (node_id)');

        $countQuery = DB::table((string) $graph->pivotTable)
            ->select($node, $via)
            ->distinct();

        if ($windowDays !== null && $occurredKey !== null) {
            $countQuery->where($occurredKey, '>=', now()->subDays($windowDays)->toDateTimeString());
        }

        $rows = DB::query()
            ->fromSub($countQuery, 'distinct_shared')
            ->select($node)
            ->selectRaw('COUNT(*) AS aggregate')
            ->groupBy($node)
            ->get();

        $buffer = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = $this->idValue($data[$node] ?? null);

            if ($id === '') {
                continue;
            }

            $buffer[] = [
                'node_id' => $id,
                'shared_count' => Row::int($data, 'aggregate'),
            ];

            if (count($buffer) >= 1000) {
                DB::table(self::COUNTS)->insert($buffer);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            DB::table(self::COUNTS)->insert($buffer);
        }

        // MySQL cannot reference a temporary table twice in one statement, so
        // the paired nodes and the unpaired nodes are written in two passes.
        DB::insert(
            'INSERT INTO '.$tables->graphSharedNodes.' (graph, node_id, shared_count, partner_count, repeat_partner_count, created_at, updated_at)
             SELECT ?, d.node_id, COALESCE(c.shared_count, 0), d.partner_count, d.repeat_partner_count, ?, ?
             FROM '.self::DEGREE.' d
             LEFT JOIN '.self::COUNTS.' c ON c.node_id = d.node_id',
            [$name, $now->toDateTimeString(), $now->toDateTimeString()],
        );

        DB::insert(
            'INSERT INTO '.$tables->graphSharedNodes.' (graph, node_id, shared_count, partner_count, repeat_partner_count, created_at, updated_at)
             SELECT ?, c.node_id, c.shared_count, 0, 0, ?, ?
             FROM '.self::COUNTS.' c
             WHERE NOT EXISTS (
                 SELECT 1 FROM '.$tables->graphSharedNodes.' g WHERE g.graph = ? AND g.node_id = c.node_id
             )',
            [$name, $now->toDateTimeString(), $now->toDateTimeString(), $name],
        );

        $this->dropTemporary(self::DEGREE);
        $this->dropTemporary(self::COUNTS);
    }

    private function assignGroups(GraphDefinition $graph, ReadModelTables $tables): void
    {
        $sets = new UnionFind;

        DB::table($tables->graphPairs)
            ->select('id', 'node_a', 'node_b')
            ->where('graph', $graph->name)
            ->chunkById(5000, function ($rows) use ($sets): void {
                foreach ($rows as $row) {
                    $data = Row::toArray($row);
                    $a = Row::string($data, 'node_a');
                    $b = Row::string($data, 'node_b');

                    if ($a === '' || $b === '') {
                        continue;
                    }

                    $sets->union($a, $b);
                }
            });

        $this->dropTemporary(self::GROUPS);
        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::GROUPS.' (node_id VARCHAR(191) NOT NULL, group_id VARCHAR(191) NOT NULL)'));
        DB::statement('CREATE INDEX '.self::GROUPS.'_node ON '.self::GROUPS.' (node_id)');

        foreach ($sets->groups() as $members) {
            sort($members);
            $groupId = $members[0] ?? null;

            if ($groupId === null) {
                continue;
            }

            foreach (array_chunk($members, 400) as $slice) {
                $buffer = [];

                foreach ($slice as $member) {
                    $buffer[] = ['node_id' => $member, 'group_id' => $groupId];
                }

                DB::table(self::GROUPS)->insert($buffer);
            }
        }

        DB::update(
            'UPDATE '.$tables->graphSharedNodes.' SET group_id = (
                 SELECT g.group_id FROM '.self::GROUPS.' g WHERE g.node_id = '.$tables->graphSharedNodes.'.node_id
             )
             WHERE graph = ?',
            [$graph->name],
        );

        $this->dropTemporary(self::GROUPS);
    }

    private function writeGroups(GraphDefinition $graph, ReadModelTables $tables): void
    {
        $rows = DB::select(
            'SELECT n.group_id,
                    COUNT(*) AS size
             FROM '.$tables->graphSharedNodes.' n
             WHERE n.graph = ? AND n.group_id IS NOT NULL
             GROUP BY n.group_id',
            [$graph->name],
        );

        $weights = DB::select(
            'SELECT n.group_id,
                    COUNT(*) AS edge_count,
                    SUM(p.weight) AS total_weight,
                    MAX(p.weight) AS max_weight
             FROM '.$tables->graphPairs.' p
             JOIN '.$tables->graphSharedNodes.' n ON n.graph = p.graph AND n.node_id = p.node_a
             WHERE p.graph = ? AND n.group_id IS NOT NULL
             GROUP BY n.group_id',
            [$graph->name],
        );

        /** @var array<string, array{size: int, edge_count: int, total_weight: int, max_weight: int}> $byGroup */
        $byGroup = [];

        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }

            $data = Row::toArray($row);
            $id = Row::string($data, 'group_id');

            if ($id === '') {
                continue;
            }

            $byGroup[$id] = [
                'size' => Row::int($data, 'size'),
                'edge_count' => 0,
                'total_weight' => 0,
                'max_weight' => 0,
            ];
        }

        foreach ($weights as $row) {
            if (! is_object($row)) {
                continue;
            }

            $data = Row::toArray($row);
            $id = Row::string($data, 'group_id');

            if ($id === '' || ! isset($byGroup[$id])) {
                continue;
            }

            $byGroup[$id]['edge_count'] = Row::int($data, 'edge_count');
            $byGroup[$id]['total_weight'] = Row::int($data, 'total_weight');
            $byGroup[$id]['max_weight'] = Row::int($data, 'max_weight');
        }

        $now = now();
        $buffer = [];

        foreach ($byGroup as $id => $group) {
            $buffer[] = [
                'graph' => $graph->name,
                'group_id' => $id,
                'size' => $group['size'],
                'edge_count' => $group['edge_count'],
                'total_weight' => $group['total_weight'],
                'max_weight' => $group['max_weight'],
                'computed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($buffer, 500) as $slice) {
            DB::table($tables->graphSharedGroups)->insert($slice);
        }
    }

    private function writeInsights(GraphDefinition $graph, ReadModelTables $tables): void
    {
        if (! $this->config->hasTable($tables->graphInsights)) {
            return;
        }

        $insights = $this->insights->compute($graph);

        DB::table($tables->graphInsights)->updateOrInsert(
            ['graph' => $graph->name, 'key' => 'shared'],
            [
                'value' => json_encode($insights->toArray(), JSON_THROW_ON_ERROR),
                'computed_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function occurredKey(GraphDefinition $graph): ?string
    {
        $configured = $graph->stringOption('occurred_key') ?? 'created_at';

        return Schema::hasColumn((string) $graph->pivotTable, $configured) ? $configured : null;
    }

    private function windowDays(GraphDefinition $graph): ?int
    {
        $value = $graph->option('window_days');

        return is_int($value) && $value > 0 ? $value : null;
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

    private function dropTemporary(string $table): void
    {
        try {
            DB::statement('DROP TABLE IF EXISTS '.$table);
        } catch (Throwable) {
            // A connection without the temporary table is fine.
        }
    }
}
