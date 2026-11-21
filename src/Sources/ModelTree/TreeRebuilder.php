<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources\ModelTree;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Support\GraphTableSweeper;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;
use SolutionForest\FilamentNetworkExplorer\Support\SqlDialect;
use Throwable;

/**
 * Builds the tree read model from an application's own table.
 *
 * Depth, root and network membership are propagated level by level in SQL.
 * Direct and downstream counts are then rolled up bottom up. No recursive CTE
 * is used, so MySQL's `cte_max_recursion_depth` cannot break a deep referral
 * chain, and only per-node aggregates are stored: the closure table is not
 * required at any size.
 */
final class TreeRebuilder
{
    private const FRONTIER = 'network_graph_frontier';

    private const ROLLUP = 'network_graph_rollup';

    public function __construct(
        private readonly NetworkExplorerConfig $config,
        private readonly SqlDialect $dialect,
        private readonly InsightCalculator $insights,
        private readonly GraphTableSweeper $sweeper,
    ) {}

    public function rebuild(GraphDefinition $graph, bool $full): GraphRebuildResult
    {
        $tables = $this->config->tables();

        if ($graph->model === null || $graph->parentKey === null || ! $this->config->hasTable($tables->graphNodes)) {
            return new GraphRebuildResult(graph: $graph->name, revision: '');
        }

        /** @var Model $model */
        $model = new $graph->model;
        $table = $model->getTable();
        $keyName = $model->getKeyName();
        $parentKey = $graph->parentKey;

        if (! $this->config->hasTable($table)) {
            return new GraphRebuildResult(graph: $graph->name, revision: '');
        }

        $occurredKey = $this->occurredKey($model, $graph);
        $hasUpdatedAt = Schema::hasColumn($table, 'updated_at');
        $intKey = $model->getKeyType() === 'int';
        $meta = $this->meta($graph->name);

        $roots = [];
        $incremental = ! $full
            && $meta !== null
            && (($hasUpdatedAt && $this->stringValue($meta, 'watermark') !== '')
                || ($intKey && $this->stringValue($meta, 'max_node') !== ''));

        if ($incremental) {
            $roots = $this->syncIncremental($graph, $table, $keyName, $parentKey, $occurredKey, $meta, $hasUpdatedAt, $intKey);

            if ($roots === null) {
                $incremental = false;
            }
        }

        if (! $incremental) {
            $this->syncFull($graph, $table, $keyName, $parentKey, $occurredKey);
            $roots = null;
        }

        if ($roots !== []) {
            try {
                $this->propagate($graph->name, $roots);
                $this->resolveCycles($graph->name, $roots);
                $this->markSharedEntities($graph->name, $roots);
                $this->computeCounts($graph->name, $roots);
                $this->writeNetworks($graph->name, $roots);
                $this->writeInsights($graph->name);
            } finally {
                $this->dropTemporaryTables();
            }
        }

        $this->writeMeta($graph->name, $table, $keyName, $hasUpdatedAt, $intKey);

        return new GraphRebuildResult(
            graph: $graph->name,
            revision: '',
            nodes: $this->count($tables->graphNodes, $graph->name),
            edges: $this->edgeCount($graph->name),
        );
    }

    private function occurredKey(Model $model, GraphDefinition $graph): ?string
    {
        $configured = $graph->stringOption('signup_key') ?? 'created_at';

        return Schema::hasColumn($model->getTable(), $configured) ? $configured : null;
    }

    /**
     * Replace the read model with a full scan of the model.
     */
    private function syncFull(
        GraphDefinition $graph,
        string $table,
        string $keyName,
        string $parentKey,
        ?string $occurredKey,
    ): void {
        $tables = $this->config->tables();

        $this->sweeper->clear($tables->graphNodes, $graph->name);
        $this->sweeper->clear($tables->graphNetworks, $graph->name);

        $columns = array_values(array_unique(array_filter([$keyName, $parentKey, $occurredKey])));
        $chunk = $this->config->rebuildChunk();

        $query = DB::table($table)->select($columns)->orderBy($keyName);

        $query->chunkById($chunk, function ($rows) use ($graph, $keyName, $parentKey, $occurredKey): void {
            $insert = [];

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $id = $this->idValue($data[$keyName] ?? null);

                if ($id === '') {
                    continue;
                }

                $parent = $this->idValue($data[$parentKey] ?? null);

                $insert[] = [
                    'graph' => $graph->name,
                    'node_id' => $id,
                    'parent_id' => $parent === '' ? null : $parent,
                    'network_id' => null,
                    'root_id' => null,
                    'depth' => null,
                    'direct_count' => 0,
                    'downstream_count' => 0,
                    'self_referral' => $parent !== '' && $parent === $id,
                    'in_cycle' => false,
                    'on_shared_entity' => false,
                    'occurred_at' => $this->timestamp($occurredKey === null ? null : ($data[$occurredKey] ?? null)),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            if ($insert !== []) {
                DB::table($this->config->tables()->graphNodes)->insert($insert);
            }
        }, $keyName);
    }

    /**
     * Refresh the nodes that changed since the previous run.
     *
     * Returns the network roots that must be recomputed, an empty list when
     * nothing changed, or null when the change cannot be scoped safely (the
     * caller then performs a full rebuild).
     *
     * @return list<string>|null
     */
    private function syncIncremental(
        GraphDefinition $graph,
        string $table,
        string $keyName,
        string $parentKey,
        ?string $occurredKey,
        object $meta,
        bool $hasUpdatedAt,
        bool $intKey,
    ): ?array {
        $tables = $this->config->tables();
        $chunk = $this->config->rebuildChunk();
        $limit = $this->config->incrementalLimit();
        $keys = [];

        if ($hasUpdatedAt) {
            $watermark = $this->stringValue($meta, 'watermark');

            if ($watermark !== '') {
                $changed = DB::table($table)
                    ->select($keyName)
                    ->where('updated_at', '>=', $watermark)
                    ->orderBy($keyName)
                    ->limit($limit + 1)
                    ->pluck($keyName);

                foreach ($changed as $value) {
                    $keys[$this->idValue($value)] = true;
                }
            }
        }

        if ($intKey && count($keys) <= $limit) {
            $maxNode = $this->stringValue($meta, 'max_node');

            if ($maxNode !== '') {
                $changed = DB::table($table)
                    ->select($keyName)
                    ->where($keyName, '>', $maxNode)
                    ->orderBy($keyName)
                    ->limit($limit + 1)
                    ->pluck($keyName);

                foreach ($changed as $value) {
                    $keys[$this->idValue($value)] = true;
                }
            }
        }

        if (count($keys) > $limit) {
            return null;
        }

        $ids = array_values(array_filter(array_keys($keys), static fn (string $id): bool => $id !== ''));

        if ($ids === []) {
            return [];
        }

        $roots = [];
        $resolved = [];

        foreach (array_chunk($ids, 400) as $slice) {
            $existing = [];

            foreach (DB::table($tables->graphNodes)->where('graph', $graph->name)->whereIn('node_id', $slice)->get() as $row) {
                $data = Row::toArray($row);
                $existing[Row::string($data, 'node_id')] = $data;

                $root = Row::string($data, 'root_id');

                if ($root !== '') {
                    $roots[$root] = true;
                }
            }

            $rows = DB::table($table)->whereIn($keyName, $slice)->get();
            $pending = [];

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $id = $this->idValue($data[$keyName] ?? null);

                if ($id === '') {
                    continue;
                }

                $parent = $this->idValue($data[$parentKey] ?? null);
                $old = $existing[$id] ?? null;
                $oldRoot = is_array($old) ? Row::string($old, 'root_id') : '';

                if ($oldRoot !== '') {
                    $roots[$oldRoot] = true;
                }

                $root = $this->resolveRoot($graph->name, $id, $resolved, 0);

                if ($root === null) {
                    return null;
                }

                $roots[$root] = true;

                if ($parent !== '' && $parent !== $id) {
                    $parentRoot = $this->resolveRoot($graph->name, $parent, $resolved, 0);

                    if ($parentRoot === null) {
                        return null;
                    }

                    $roots[$parentRoot] = true;
                }

                $pending[] = [
                    'graph' => $graph->name,
                    'node_id' => $id,
                    'parent_id' => $parent === '' ? null : $parent,
                    'self_referral' => $parent !== '' && $parent === $id,
                    'occurred_at' => $this->timestamp($occurredKey === null ? null : ($data[$occurredKey] ?? null)),
                    'updated_at' => now(),
                ];
            }

            if ($pending !== []) {
                DB::table($tables->graphNodes)->upsert(
                    $pending,
                    ['graph', 'node_id'],
                    ['parent_id', 'self_referral', 'occurred_at', 'updated_at'],
                );
            }
        }

        return array_values(array_filter(array_keys($roots), static fn (string $root): bool => $root !== ''));
    }

    /**
     * @param  array<string, string>  $cache
     */
    private function resolveRoot(string $graph, string $node, array &$cache, int $hops): ?string
    {
        if (isset($cache[$node])) {
            return $cache[$node] === '' ? null : $cache[$node];
        }

        if ($hops > 1024) {
            return null;
        }

        $row = DB::table($this->config->tables()->graphNodes)
            ->where('graph', $graph)
            ->where('node_id', $node)
            ->first();

        if (! is_object($row)) {
            return $cache[$node] = $node;
        }

        $data = Row::toArray($row);
        $parent = Row::string($data, 'parent_id');
        $root = Row::string($data, 'root_id');

        if ($parent === '' || $parent === $node) {
            return $cache[$node] = $node;
        }

        if ($root !== '') {
            return $cache[$node] = $root;
        }

        $parentExists = DB::table($this->config->tables()->graphNodes)
            ->where('graph', $graph)
            ->where('node_id', $parent)
            ->exists();

        if (! $parentExists) {
            return $cache[$node] = $node;
        }

        $resolved = $this->resolveRoot($graph, $parent, $cache, $hops + 1);

        if ($resolved === null) {
            return null;
        }

        return $cache[$node] = $resolved;
    }

    /**
     * Assign network, root and depth by walking one level at a time.
     *
     * A null `$roots` seeds every detected root for a full rebuild. Otherwise
     * only the given networks are expanded (incremental).
     *
     * @param  list<string>|null  $roots
     */
    private function propagate(string $graph, ?array $roots): void
    {
        $nodes = $this->config->tables()->graphNodes;
        $this->createTemporaryTables();

        DB::table(self::FRONTIER)->delete();

        if ($roots === null) {
            DB::table($nodes)->where('graph', $graph)->update([
                'depth' => null,
                'network_id' => null,
                'root_id' => null,
                'in_cycle' => false,
                'direct_count' => 0,
                'downstream_count' => 0,
            ]);

            DB::insert(
                'INSERT INTO '.self::FRONTIER.' (node_id, root_id, depth)
                 SELECT g.node_id, g.node_id, 0 FROM '.$nodes.' g
                 WHERE g.graph = ?
                   AND (g.parent_id IS NULL
                        OR g.parent_id = g.node_id
                        OR NOT EXISTS (SELECT 1 FROM '.$nodes.' p WHERE p.graph = g.graph AND p.node_id = g.parent_id))',
                [$graph],
            );
        } else {
            $rows = [];

            foreach ($roots as $root) {
                $rows[] = ['node_id' => $root, 'root_id' => $root, 'depth' => 0];
            }

            if ($rows !== []) {
                DB::table(self::FRONTIER)->insert($rows);
            }

            $inCycle = DB::table($nodes)->where('graph', $graph);
            $this->applyScope($inCycle, $roots);
            $inCycle->update(['in_cycle' => false]);
        }

        DB::update(
            'UPDATE '.$nodes.'
             SET depth = 0, network_id = node_id, root_id = node_id
             WHERE graph = ? AND node_id IN (SELECT node_id FROM '.self::FRONTIER.')',
            [$graph],
        );

        $this->expandLevels($graph, $roots);
    }

    /**
     * @param  list<string>|null  $roots
     */
    private function expandLevels(string $graph, ?array $roots): void
    {
        $nodes = $this->config->tables()->graphNodes;
        $depth = 0;

        $mysql = in_array($this->dialect->driver(), ['mysql', 'mariadb'], true);

        while (true) {
            // MySQL cannot reopen a temporary table twice in one statement, so
            // the frontier is joined once instead of being read by three
            // correlated subqueries.
            if ($mysql) {
                DB::update(
                    'UPDATE '.$nodes.' n
                     JOIN '.self::FRONTIER.' f ON f.node_id = n.parent_id
                     SET n.depth = f.depth + 1,
                         n.network_id = f.root_id,
                         n.root_id = f.root_id
                     WHERE n.graph = ?
                       AND n.parent_id <> n.node_id
                       AND n.in_cycle = FALSE',
                    [$graph],
                );
            } else {
                DB::update(
                    'UPDATE '.$nodes.'
                     SET depth = (SELECT f.depth + 1 FROM '.self::FRONTIER.' f WHERE f.node_id = '.$nodes.'.parent_id),
                         network_id = (SELECT f.root_id FROM '.self::FRONTIER.' f WHERE f.node_id = '.$nodes.'.parent_id),
                         root_id = (SELECT f.root_id FROM '.self::FRONTIER.' f WHERE f.node_id = '.$nodes.'.parent_id)
                     WHERE graph = ?
                       AND parent_id IN (SELECT node_id FROM '.self::FRONTIER.')
                       AND parent_id <> node_id
                       AND in_cycle = FALSE',
                    [$graph],
                );
            }

            DB::table(self::FRONTIER)->delete();

            [$scope, $bindings] = $this->scopeSql($roots);

            DB::insert(
                'INSERT INTO '.self::FRONTIER.' (node_id, root_id, depth)
                 SELECT node_id, root_id, depth FROM '.$nodes.'
                 WHERE graph = ? AND '.$scope.' AND depth = ? AND in_cycle = FALSE',
                [$graph, ...$bindings, $depth + 1],
            );

            if (DB::table(self::FRONTIER)->count() === 0) {
                break;
            }

            $depth++;

            if ($depth > 100000) {
                break;
            }
        }
    }

    /**
     * Attach nodes that are not reachable from a root (a referral cycle).
     *
     * @param  list<string>|null  $roots
     */
    private function resolveCycles(string $graph, ?array $roots): void
    {
        $nodes = $this->config->tables()->graphNodes;
        $guard = 0;

        while ($guard < 100000) {
            $guard++;

            $seed = DB::table($nodes)->where('graph', $graph)->whereNull('network_id')->orderBy('node_id')->value('node_id');

            if (! is_string($seed) || $seed === '') {
                return;
            }

            $path = [];
            $seen = [];
            $current = $seed;
            $cycleStart = 0;

            while (true) {
                if (isset($seen[$current])) {
                    $cycleStart = $seen[$current];

                    break;
                }

                $seen[$current] = count($path);
                $path[] = $current;

                $row = DB::table($nodes)->where('graph', $graph)->where('node_id', $current)->first();

                if (! is_object($row)) {
                    $cycleStart = count($path) - 1;

                    break;
                }

                $parent = Row::string(Row::toArray($row), 'parent_id');

                if ($parent === '' || $parent === $current) {
                    $cycleStart = count($path) - 1;

                    break;
                }

                $current = $parent;

                if (count($path) > 100000) {
                    $cycleStart = 0;

                    break;
                }
            }

            $cycle = array_slice($path, $cycleStart);
            sort($cycle);

            $root = $cycle[0] ?? $seed;

            foreach (array_chunk($cycle, 400) as $slice) {
                DB::table($nodes)
                    ->where('graph', $graph)
                    ->whereIn('node_id', $slice)
                    ->update([
                        'depth' => 0,
                        'network_id' => $root,
                        'root_id' => $root,
                        'in_cycle' => true,
                    ]);
            }

            $this->propagateCycleChildren($graph, $root);
        }
    }

    private function propagateCycleChildren(string $graph, string $root): void
    {
        $nodes = $this->config->tables()->graphNodes;

        DB::table(self::FRONTIER)->delete();
        DB::table(self::FRONTIER)->insert(['node_id' => $root, 'root_id' => $root, 'depth' => 0]);

        DB::update(
            'UPDATE '.$nodes.'
             SET depth = 0, network_id = node_id, root_id = node_id
             WHERE graph = ? AND node_id IN (SELECT node_id FROM '.self::FRONTIER.')',
            [$graph],
        );

        $this->expandLevels($graph, [$root]);
    }

    /**
     * Flag nodes whose id appears as an attribute on a linked entity.
     *
     * @param  list<string>|null  $roots
     */
    private function markSharedEntities(string $graph, ?array $roots): void
    {
        $tables = $this->config->tables();
        $nodes = $tables->graphNodes;
        [$scope, $bindings] = $this->scopeSql($roots);

        DB::table($nodes)->where('graph', $graph)->update(['on_shared_entity' => false]);

        if (! $this->config->hasTable($tables->entityLinks) || ! $this->config->hasTable($tables->entityAttributeLinks)) {
            return;
        }

        DB::update(
            'UPDATE '.$nodes.'
             SET on_shared_entity = TRUE
             WHERE graph = ? AND '.$scope.'
               AND node_id IN (
                   SELECT attribute_id FROM '.$tables->entityAttributeLinks.'
                   WHERE entity_id IN (
                       SELECT entity_a FROM '.$tables->entityLinks.'
                       UNION
                       SELECT entity_b FROM '.$tables->entityLinks.'
                   )
               )',
            [$graph, ...$bindings],
        );
    }

    /**
     * Roll up direct and downstream counts, deepest level first.
     *
     * @param  list<string>|null  $roots
     */
    private function computeCounts(string $graph, ?array $roots): void
    {
        $nodes = $this->config->tables()->graphNodes;
        [$scope, $bindings] = $this->scopeSql($roots);

        DB::table($nodes)->where('graph', $graph)->update([
            'direct_count' => 0,
            'downstream_count' => 0,
        ]);

        [$childScope, $childBindings] = $this->scopeSql($roots, 'c.');

        DB::table(self::ROLLUP)->delete();
        DB::insert(
            'INSERT INTO '.self::ROLLUP.' (parent_id, add_count)
             SELECT c.parent_id, COUNT(*) FROM '.$nodes.' c
             JOIN '.$nodes.' p ON p.graph = c.graph AND p.node_id = c.parent_id AND p.network_id = c.network_id
             WHERE c.graph = ? AND '.$childScope.' AND c.parent_id IS NOT NULL
             GROUP BY c.parent_id',
            [$graph, ...$childBindings],
        );

        if (in_array($this->dialect->driver(), ['mysql', 'mariadb'], true)) {
            DB::update(
                'UPDATE '.$nodes.' n
                 JOIN '.self::ROLLUP.' r ON r.parent_id = n.node_id
                 SET n.direct_count = r.add_count
                 WHERE n.graph = ?',
                [$graph],
            );
        } else {
            DB::update(
                'UPDATE '.$nodes.'
                 SET direct_count = (SELECT r.add_count FROM '.self::ROLLUP.' r WHERE r.parent_id = '.$nodes.'.node_id)
                 WHERE graph = ? AND node_id IN (SELECT parent_id FROM '.self::ROLLUP.')',
                [$graph],
            );
        }

        $maxDepth = DB::table($nodes)->where('graph', $graph)->max('depth');
        $maxDepth = is_numeric($maxDepth) ? (int) $maxDepth : 0;

        for ($depth = $maxDepth; $depth >= 1; $depth--) {
            DB::table(self::ROLLUP)->delete();
            DB::insert(
                'INSERT INTO '.self::ROLLUP.' (parent_id, add_count)
                 SELECT c.parent_id, COUNT(*) + COALESCE(SUM(c.downstream_count), 0) FROM '.$nodes.' c
                 JOIN '.$nodes.' p ON p.graph = c.graph AND p.node_id = c.parent_id AND p.network_id = c.network_id
                 WHERE c.graph = ? AND '.$childScope.' AND c.depth = ? AND c.parent_id IS NOT NULL
                 GROUP BY c.parent_id',
                [$graph, ...$childBindings, $depth],
            );

            if (in_array($this->dialect->driver(), ['mysql', 'mariadb'], true)) {
                DB::update(
                    'UPDATE '.$nodes.' n
                     JOIN '.self::ROLLUP.' r ON r.parent_id = n.node_id
                     SET n.downstream_count = n.downstream_count + r.add_count
                     WHERE n.graph = ?',
                    [$graph],
                );
            } else {
                DB::update(
                    'UPDATE '.$nodes.'
                     SET downstream_count = downstream_count + (SELECT r.add_count FROM '.self::ROLLUP.' r WHERE r.parent_id = '.$nodes.'.node_id)
                     WHERE graph = ? AND node_id IN (SELECT parent_id FROM '.self::ROLLUP.')',
                    [$graph],
                );
            }
        }
    }

    /**
     * @param  list<string>|null  $roots
     */
    private function writeNetworks(string $graph, ?array $roots): void
    {
        $tables = $this->config->tables();
        $networks = $tables->graphNetworks;

        if (! $this->config->hasTable($networks)) {
            return;
        }

        $query = DB::table($networks)->where('graph', $graph);

        if ($roots === null) {
            $query->delete();
        } elseif ($roots !== []) {
            $query->whereIn('network_id', $roots)->delete();
        }

        [$scope, $bindings] = $this->scopeSql($roots);
        $self = $this->dialect->booleanSum('self_referral');
        $cycle = $this->dialect->booleanSum('in_cycle');
        $onEntity = $this->dialect->booleanSum('on_shared_entity');

        $rows = DB::select(
            'SELECT network_id,
                    MIN(root_id) AS root_id,
                    COUNT(*) AS size,
                    MAX(depth) AS max_depth,
                    MAX(direct_count) AS max_direct,
                    MAX(downstream_count) AS max_downstream,
                    '.$self.' AS self_referral_count,
                    '.$cycle.' AS cycle_count,
                    '.$onEntity.' AS on_entity_count
             FROM '.$tables->graphNodes.'
             WHERE graph = ? AND '.$scope.'
             GROUP BY network_id
             HAVING COUNT(*) >= ?
             ORDER BY network_id',
            [$graph, ...$bindings, $this->config->minNetworkSize()],
        );

        $buffer = [];

        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }

            $data = Row::toArray($row);
            $networkId = Row::string($data, 'network_id');

            if ($networkId === '') {
                continue;
            }

            $buffer[] = [
                'graph' => $graph,
                'network_id' => $networkId,
                'root_id' => Row::string($data, 'root_id'),
                'size' => Row::int($data, 'size'),
                'max_depth' => Row::int($data, 'max_depth'),
                'max_direct' => Row::int($data, 'max_direct'),
                'max_downstream' => Row::int($data, 'max_downstream'),
                'self_referral_count' => Row::int($data, 'self_referral_count'),
                'cycle_count' => Row::int($data, 'cycle_count'),
                'on_entity_count' => Row::int($data, 'on_entity_count'),
                'computed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (count($buffer) >= 500) {
                DB::table($networks)->upsert($buffer, ['graph', 'network_id'], [
                    'root_id', 'size', 'max_depth', 'max_direct', 'max_downstream',
                    'self_referral_count', 'cycle_count', 'on_entity_count', 'computed_at', 'updated_at',
                ]);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            DB::table($networks)->upsert($buffer, ['graph', 'network_id'], [
                'root_id', 'size', 'max_depth', 'max_direct', 'max_downstream',
                'self_referral_count', 'cycle_count', 'on_entity_count', 'computed_at', 'updated_at',
            ]);
        }
    }

    private function writeInsights(string $graph): void
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphInsights)) {
            return;
        }

        $insights = $this->insights->compute($graph);

        DB::table($tables->graphInsights)->updateOrInsert(
            ['graph' => $graph, 'key' => 'referral'],
            [
                'value' => json_encode($insights->toArray(), JSON_THROW_ON_ERROR),
                'computed_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function writeMeta(string $graph, string $table, string $keyName, bool $hasUpdatedAt, bool $intKey): void
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphMeta)) {
            return;
        }

        $watermark = $hasUpdatedAt ? DB::table($table)->max('updated_at') : null;
        $maxNode = $intKey ? DB::table($table)->max($keyName) : null;

        DB::table($tables->graphMeta)->updateOrInsert(
            ['graph' => $graph],
            [
                'watermark' => is_scalar($watermark) ? (string) $watermark : null,
                'max_node' => is_scalar($maxNode) ? (string) $maxNode : null,
                'node_count' => $this->count($tables->graphNodes, $graph),
                'network_count' => $this->config->hasTable($tables->graphNetworks)
                    ? $this->count($tables->graphNetworks, $graph)
                    : 0,
                'synced_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    private function meta(string $graph): ?object
    {
        $table = $this->config->tables()->graphMeta;

        if (! $this->config->hasTable($table)) {
            return null;
        }

        $row = DB::table($table)->where('graph', $graph)->first();

        return is_object($row) ? $row : null;
    }

    private function count(string $table, string $graph): int
    {
        return DB::table($table)->where('graph', $graph)->count();
    }

    private function edgeCount(string $graph): int
    {
        return DB::table($this->config->tables()->graphNodes)
            ->where('graph', $graph)
            ->whereNotNull('parent_id')
            ->whereColumn('parent_id', '<>', 'node_id')
            ->count();
    }

    /**
     * @param  list<string>|null  $roots
     */
    private function applyScope(Builder $query, ?array $roots): void
    {
        if ($roots !== null) {
            $query->whereIn('network_id', $roots);
        }
    }

    /**
     * @param  list<string>|null  $roots
     * @return array{0: string, 1: list<string>}
     */
    private function scopeSql(?array $roots, string $prefix = ''): array
    {
        if ($roots === null) {
            return ['1 = 1', []];
        }

        $roots = array_values(array_unique($roots));

        if ($roots === []) {
            return ['1 = 0', []];
        }

        return [$prefix.'network_id IN ('.implode(',', array_fill(0, count($roots), '?')).')', $roots];
    }

    private function createTemporaryTables(): void
    {
        $this->dropTemporaryTables();

        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::FRONTIER.' (node_id VARCHAR(191) NOT NULL, root_id VARCHAR(191) NOT NULL, depth INTEGER NOT NULL)'));
        DB::statement('CREATE INDEX '.self::FRONTIER.'_node ON '.self::FRONTIER.' (node_id)');
        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::ROLLUP.' (parent_id VARCHAR(191) NOT NULL, add_count INTEGER NOT NULL)'));
        DB::statement('CREATE INDEX '.self::ROLLUP.'_parent ON '.self::ROLLUP.' (parent_id)');
    }

    private function dropTemporaryTables(): void
    {
        foreach ([self::FRONTIER, self::ROLLUP] as $table) {
            try {
                DB::statement('DROP TABLE IF EXISTS '.$table);
            } catch (Throwable) {
                // A connection without the temporary table is fine.
            }
        }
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

    private function stringValue(object $row, string $key): string
    {
        return Row::string(Row::toArray($row), $key);
    }
}
