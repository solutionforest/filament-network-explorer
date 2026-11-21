<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources\ModelTree;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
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

    private const NEXT = 'network_graph_next';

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

        // Read the high-water marks before scanning: rows written while the
        // rebuild runs are then picked up by the next incremental run.
        $watermark = $hasUpdatedAt ? DB::table($table)->max('updated_at') : null;
        $maxNode = $intKey ? DB::table($table)->max($keyName) : null;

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
                $scope = $this->propagate($graph->name, $roots);
                $scope = $this->resolveCycles($graph->name, $scope);
                $this->markSharedEntities($graph->name, $scope);
                $this->computeCounts($graph->name, $scope);
                $this->writeNetworks($graph->name, $scope);
                $this->writeInsights($graph->name);
            } finally {
                $this->dropTemporaryTables();
            }
        }

        $this->writeMeta($graph->name, $watermark, $maxNode);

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

        $deletedRoots = $this->removeDeletedNodes($graph->name, $table, $keyName, $limit);

        if ($deletedRoots === null) {
            return null;
        }

        foreach ($deletedRoots as $root) {
            $roots[$root] = true;
        }

        return array_values(array_filter(array_map('strval', array_keys($roots)), static fn (string $root): bool => $root !== ''));
    }

    /**
     * Drop read-model nodes whose source row was deleted and return the
     * networks they belonged to, or null when there are too many to scope.
     *
     * The id scan only runs when the read model holds more nodes than the
     * source table, so an insert/update-only run stays O(changes).
     *
     * @return list<string>|null
     */
    private function removeDeletedNodes(string $graph, string $table, string $keyName, int $limit): ?array
    {
        $nodes = $this->config->tables()->graphNodes;

        if ($this->count($nodes, $graph) <= DB::table($table)->count()) {
            return [];
        }

        $missing = [];
        $tooMany = false;

        DB::table($nodes)
            ->select('id', 'node_id', 'root_id')
            ->where('graph', $graph)
            ->chunkById(1000, function ($rows) use ($table, $keyName, $limit, &$missing, &$tooMany): bool {
                $batch = [];

                foreach ($rows as $row) {
                    $data = Row::toArray($row);
                    $batch[Row::string($data, 'node_id')] = Row::string($data, 'root_id');
                }

                foreach (DB::table($table)->whereIn($keyName, array_map('strval', array_keys($batch)))->pluck($keyName) as $key) {
                    unset($batch[$this->idValue($key)]);
                }

                $missing += $batch;

                if (count($missing) > $limit) {
                    $tooMany = true;

                    return false;
                }

                return true;
            });

        if ($tooMany) {
            return null;
        }

        foreach (array_chunk(array_map('strval', array_keys($missing)), 400) as $slice) {
            DB::table($nodes)->where('graph', $graph)->whereIn('node_id', $slice)->delete();
        }

        return array_values(array_unique(array_filter($missing, static fn (string $root): bool => $root !== '')));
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
     * A null `$roots` rebuilds every node. Otherwise only the given networks
     * are reset and walked again (incremental). Returns the networks the
     * later steps must recompute: null for all, or the old roots plus every
     * new root found here.
     *
     * @param  list<string>|null  $roots
     * @return list<string>|null
     */
    private function propagate(string $graph, ?array $roots): ?array
    {
        $nodes = $this->config->tables()->graphNodes;
        $this->createTemporaryTables();

        $this->updateScoped($graph, $roots, [
            'depth' => null,
            'network_id' => null,
            'root_id' => null,
            'in_cycle' => false,
            'direct_count' => 0,
            'downstream_count' => 0,
            'on_shared_entity' => false,
        ]);

        if ($roots !== null) {
            DB::table($nodes)->where('graph', $graph)->whereNull('network_id')->update([
                'depth' => null,
                'root_id' => null,
                'in_cycle' => false,
            ]);
        }

        $table = $this->raw($nodes);

        DB::insert(
            'INSERT INTO '.self::FRONTIER.' (node_id, root_id, depth)
             SELECT g.node_id, g.node_id, 0 FROM '.$table.' g
             WHERE g.graph = ? AND g.network_id IS NULL
               AND (g.parent_id IS NULL
                    OR g.parent_id = g.node_id
                    OR NOT EXISTS (SELECT 1 FROM '.$table.' p WHERE p.graph = g.graph AND p.node_id = g.parent_id))',
            [$graph],
        );

        DB::update(
            'UPDATE '.$table.'
             SET depth = 0, network_id = node_id, root_id = node_id
             WHERE graph = ? AND node_id IN (SELECT node_id FROM '.self::FRONTIER.')',
            [$graph],
        );

        $scope = null;

        if ($roots !== null) {
            $seeds = [];

            foreach (DB::select('SELECT node_id FROM '.self::FRONTIER) as $row) {
                if (is_object($row)) {
                    $seeds[] = Row::string(Row::toArray($row), 'node_id');
                }
            }

            $scope = $this->mergeScope($roots, $seeds);
        }

        $this->expandLevels($graph);

        return $scope;
    }

    /**
     * Expand the frontier one level at a time.
     *
     * Children are staged in a second temporary table and only unassigned
     * nodes (`network_id IS NULL`) are touched, so every node is visited once
     * and a referral cycle can never make the walk loop.
     */
    private function expandLevels(string $graph): void
    {
        $nodes = $this->raw($this->config->tables()->graphNodes);
        $mysql = in_array($this->dialect->driver(), ['mysql', 'mariadb'], true);

        for ($level = 0; $level < 1_000_000; $level++) {
            DB::delete('DELETE FROM '.self::NEXT);

            $staged = DB::insert(
                'INSERT INTO '.self::NEXT.' (node_id, root_id, depth)
                 SELECT n.node_id, f.root_id, f.depth + 1 FROM '.$nodes.' n
                 JOIN '.self::FRONTIER.' f ON f.node_id = n.parent_id
                 WHERE n.graph = ? AND n.network_id IS NULL AND n.parent_id <> n.node_id',
                [$graph],
            );

            if (! $staged || $this->temporaryCount(self::NEXT) === 0) {
                break;
            }

            if ($mysql) {
                DB::update(
                    'UPDATE '.$nodes.' n
                     JOIN '.self::NEXT.' x ON x.node_id = n.node_id
                     SET n.depth = x.depth, n.network_id = x.root_id, n.root_id = x.root_id
                     WHERE n.graph = ?',
                    [$graph],
                );
            } else {
                DB::update(
                    'UPDATE '.$nodes.'
                     SET depth = (SELECT x.depth FROM '.self::NEXT.' x WHERE x.node_id = '.$nodes.'.node_id),
                         network_id = (SELECT x.root_id FROM '.self::NEXT.' x WHERE x.node_id = '.$nodes.'.node_id),
                         root_id = (SELECT x.root_id FROM '.self::NEXT.' x WHERE x.node_id = '.$nodes.'.node_id)
                     WHERE graph = ? AND node_id IN (SELECT node_id FROM '.self::NEXT.')',
                    [$graph],
                );
            }

            DB::delete('DELETE FROM '.self::FRONTIER);
            DB::insert('INSERT INTO '.self::FRONTIER.' (node_id, root_id, depth) SELECT node_id, root_id, depth FROM '.self::NEXT);
        }
    }

    /**
     * Attach nodes that no root reached: referral cycles and their subtrees.
     *
     * Seeds are taken in node id order behind a moving cursor, so each seed
     * is tried once. A seed walks up its parents until it finds a cycle (all
     * members become depth-0 roots of one network), a node that already has
     * a network, or a top without a parent.
     *
     * @param  list<string>|null  $scope
     * @return list<string>|null
     */
    private function resolveCycles(string $graph, ?array $scope): ?array
    {
        $nodes = $this->config->tables()->graphNodes;
        $created = [];
        $cursor = null;

        while (true) {
            $query = DB::table($nodes)->where('graph', $graph)->whereNull('network_id')->orderBy('node_id');

            if ($cursor !== null) {
                $query->where('node_id', '>', $cursor);
            }

            $seed = $query->value('node_id');

            if (! is_string($seed) || $seed === '') {
                break;
            }

            $cursor = $seed;
            $created[] = $this->attachUnreached($graph, $seed);
            $this->expandLevels($graph);
        }

        return $scope === null ? null : $this->mergeScope($scope, array_values(array_filter($created)));
    }

    /**
     * Seed the frontier for one unreached node and return its network id.
     */
    private function attachUnreached(string $graph, string $seed): string
    {
        $nodes = $this->config->tables()->graphNodes;
        $path = [];
        $seen = [];
        $current = $seed;
        $row = $this->nodeRow($graph, $seed);

        DB::delete('DELETE FROM '.self::FRONTIER);

        while ($row !== null && count($path) < 1_000_000) {
            $network = Row::string($row, 'network_id');

            if ($network !== '') {
                $this->seedFrontier([[$current, Row::string($row, 'root_id'), Row::int($row, 'depth')]]);

                return $network;
            }

            $seen[$current] = count($path);
            $path[] = $current;
            $parent = Row::string($row, 'parent_id');

            if (isset($seen[$parent])) {
                $cycle = array_slice($path, $seen[$parent]);
                sort($cycle);
                $root = $cycle[0];

                foreach (array_chunk($cycle, 400) as $slice) {
                    DB::table($nodes)->where('graph', $graph)->whereIn('node_id', $slice)->update([
                        'depth' => 0,
                        'network_id' => $root,
                        'root_id' => $root,
                        'in_cycle' => true,
                    ]);

                    $this->seedFrontier(array_map(static fn (string $id): array => [$id, $root, 0], $slice));
                }

                return $root;
            }

            $parentRow = $parent === '' || $parent === $current ? null : $this->nodeRow($graph, $parent);

            if ($parentRow === null) {
                break;
            }

            $current = $parent;
            $row = $parentRow;
        }

        DB::table($nodes)->where('graph', $graph)->where('node_id', $current)->update([
            'depth' => 0,
            'network_id' => $current,
            'root_id' => $current,
        ]);
        $this->seedFrontier([[$current, $current, 0]]);

        return $current;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function nodeRow(string $graph, string $node): ?array
    {
        $row = DB::table($this->config->tables()->graphNodes)
            ->select('node_id', 'parent_id', 'network_id', 'root_id', 'depth')
            ->where('graph', $graph)
            ->where('node_id', $node)
            ->first();

        return is_object($row) ? Row::toArray($row) : null;
    }

    /**
     * Flag nodes whose id appears as an attribute on a linked entity.
     *
     * @param  list<string>|null  $roots
     */
    private function markSharedEntities(string $graph, ?array $roots): void
    {
        $tables = $this->config->tables();
        [$scope, $bindings] = $this->scopeSql($roots);

        $this->updateScoped($graph, $roots, ['on_shared_entity' => false]);

        if (! $this->config->hasTable($tables->entityLinks) || ! $this->config->hasTable($tables->entityAttributeLinks)) {
            return;
        }

        $links = $this->raw($tables->entityLinks);

        DB::update(
            'UPDATE '.$this->raw($tables->graphNodes).'
             SET on_shared_entity = TRUE
             WHERE graph = ? AND '.$scope.'
               AND node_id IN (
                   SELECT attribute_id FROM '.$this->raw($tables->entityAttributeLinks).'
                   WHERE entity_id IN (
                       SELECT entity_a FROM '.$links.'
                       UNION
                       SELECT entity_b FROM '.$links.'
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
        $nodes = $this->raw($this->config->tables()->graphNodes);
        [$scope, $bindings] = $this->scopeSql($roots);
        $mysql = in_array($this->dialect->driver(), ['mysql', 'mariadb'], true);

        $this->updateScoped($graph, $roots, ['direct_count' => 0, 'downstream_count' => 0]);

        [$childScope, $childBindings] = $this->scopeSql($roots, 'c.');

        DB::delete('DELETE FROM '.self::ROLLUP);
        DB::insert(
            'INSERT INTO '.self::ROLLUP.' (parent_id, add_count)
             SELECT c.parent_id, COUNT(*) FROM '.$nodes.' c
             JOIN '.$nodes.' p ON p.graph = c.graph AND p.node_id = c.parent_id AND p.network_id = c.network_id
             WHERE c.graph = ? AND '.$childScope.' AND c.parent_id IS NOT NULL
             GROUP BY c.parent_id',
            [$graph, ...$childBindings],
        );

        if ($mysql) {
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

        $max = DB::selectOne('SELECT MAX(depth) AS max_depth FROM '.$nodes.' WHERE graph = ? AND '.$scope, [$graph, ...$bindings]);
        $maxDepth = is_object($max) ? Row::int(Row::toArray($max), 'max_depth') : 0;

        for ($depth = $maxDepth; $depth >= 1; $depth--) {
            DB::delete('DELETE FROM '.self::ROLLUP);
            DB::insert(
                'INSERT INTO '.self::ROLLUP.' (parent_id, add_count)
                 SELECT c.parent_id, COUNT(*) + COALESCE(SUM(c.downstream_count), 0) FROM '.$nodes.' c
                 JOIN '.$nodes.' p ON p.graph = c.graph AND p.node_id = c.parent_id AND p.network_id = c.network_id
                 WHERE c.graph = ? AND '.$childScope.' AND c.depth = ? AND c.parent_id IS NOT NULL
                 GROUP BY c.parent_id',
                [$graph, ...$childBindings, $depth],
            );

            if ($mysql) {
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
             FROM '.$this->raw($tables->graphNodes).'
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

    private function writeMeta(string $graph, mixed $watermark, mixed $maxNode): void
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphMeta)) {
            return;
        }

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
     * @param  array<string, mixed>  $values
     */
    private function updateScoped(string $graph, ?array $roots, array $values): void
    {
        $nodes = $this->config->tables()->graphNodes;

        if ($roots === null) {
            DB::table($nodes)->where('graph', $graph)->update($values);

            return;
        }

        foreach (array_chunk(array_values(array_unique($roots)), 400) as $slice) {
            DB::table($nodes)->where('graph', $graph)->whereIn('network_id', $slice)->update($values);
        }
    }

    /**
     * @param  list<string>  $scope
     * @param  list<string>  $extra
     * @return list<string>
     */
    private function mergeScope(array $scope, array $extra): array
    {
        return array_values(array_unique([...$scope, ...$extra]));
    }

    /**
     * @param  list<array{0: string, 1: string, 2: int}>  $rows
     */
    private function seedFrontier(array $rows): void
    {
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::insert(
                'INSERT INTO '.self::FRONTIER.' (node_id, root_id, depth) VALUES '.implode(', ', array_fill(0, count($chunk), '(?, ?, ?)')),
                array_merge(...array_map(static fn (array $row): array => [$row[0], $row[1], $row[2]], $chunk)),
            );
        }
    }

    private function temporaryCount(string $table): int
    {
        $row = DB::selectOne('SELECT COUNT(*) AS aggregate FROM '.$table);

        return is_object($row) ? Row::int(Row::toArray($row), 'aggregate') : 0;
    }

    /**
     * Raw SQL bypasses the query builder, so it must add the table prefix.
     */
    private function raw(string $table): string
    {
        return DB::connection()->getTablePrefix().$table;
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
        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::NEXT.' (node_id VARCHAR(191) NOT NULL, root_id VARCHAR(191) NOT NULL, depth INTEGER NOT NULL)'));
        DB::statement('CREATE INDEX '.self::NEXT.'_node ON '.self::NEXT.' (node_id)');
        DB::statement(str_replace('VARCHAR(191)', $this->dialect->varchar(), 'CREATE TEMPORARY TABLE '.self::ROLLUP.' (parent_id VARCHAR(191) NOT NULL, add_count INTEGER NOT NULL)'));
        DB::statement('CREATE INDEX '.self::ROLLUP.'_parent ON '.self::ROLLUP.' (parent_id)');
    }

    private function dropTemporaryTables(): void
    {
        foreach ([self::FRONTIER, self::NEXT, self::ROLLUP] as $table) {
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
