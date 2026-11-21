<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Data\Coordinates;
use SolutionForest\FilamentNetworkExplorer\Data\EntityNode;
use SolutionForest\FilamentNetworkExplorer\Data\SearchResult;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Generic server-side search over the read-model tables.
 */
final class ReadModelGraphSearch implements GraphSearch
{
    public function __construct(
        private readonly NetworkExplorerConfig $config,
        private readonly GraphRevision $revision,
        private readonly GraphManager $graphs,
    ) {}

    public function search(string $query, int $limit, bool $includeSensitive = true): array
    {
        $term = trim($query);

        if ($term === '') {
            return [];
        }

        $limit = max(1, min(100, $limit));
        $like = '%'.$term.'%';

        $results = [];
        $seen = [];

        foreach ($this->entityMatches($like, $limit, $includeSensitive) as $result) {
            $key = $result->type.':'.$result->id;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $results[] = $result;

            if (count($results) >= $limit) {
                return $results;
            }
        }

        foreach ($this->networkMatches($like, $limit, $includeSensitive) as $result) {
            $key = $result->type.':'.$result->id;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $results[] = $result;

            if (count($results) >= $limit) {
                return $results;
            }
        }

        foreach ($this->userMatches($like, $limit, $includeSensitive) as $result) {
            $key = $result->type.':'.$result->id;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $results[] = $result;

            if (count($results) >= $limit) {
                return $results;
            }
        }

        foreach ($this->graphNodeMatches($term, $limit, $includeSensitive) as $result) {
            $key = $result->type.':'.$result->id;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $results[] = $result;

            if (count($results) >= $limit) {
                return $results;
            }
        }

        return $results;
    }

    public function entity(string $entityId): ?EntityNode
    {
        $table = $this->config->tables()->entityClusterMembers;

        if (! $this->config->hasTable($table)) {
            return null;
        }

        $row = DB::table($table)->where('entity_id', $entityId)->first();

        if (! is_object($row)) {
            return null;
        }

        $data = Row::toArray($row);

        return new EntityNode(
            id: Row::string($data, 'entity_id'),
            fingerprint: Row::string($data, 'fingerprint'),
            model: Row::string($data, 'model'),
            os: Row::string($data, 'os'),
            attributeCount: Row::int($data, 'attribute_count'),
            attributes: Row::stringList($data, 'attributes'),
            position: $this->coordinates($data),
        );
    }

    public function revision(): string
    {
        $tables = $this->config->tables();

        return $this->revision->forGraph(
            'search',
            $tables->entityClusterMembers,
            $tables->referralStats,
            $tables->referralClosure,
        );
    }

    /**
     * @return list<SearchResult>
     */
    private function entityMatches(string $like, int $limit, bool $includeSensitive): array
    {
        $table = $this->config->tables()->entityClusterMembers;

        if (! $this->config->hasTable($table)) {
            return [];
        }

        $query = DB::table($table)
            ->select('entity_id', 'model')
            ->orderBy('entity_id')
            ->limit($limit);

        if ($includeSensitive) {
            $query
                ->addSelect('fingerprint')
                ->where(function (Builder $query) use ($like): void {
                    $query->where('entity_id', 'like', $like)
                        ->orWhere('fingerprint', 'like', $like)
                        ->orWhere('model', 'like', $like)
                        ->orWhere('attributes', 'like', $like);
                });
        } else {
            $query->where(function (Builder $query) use ($like): void {
                $query->where('model', 'like', $like)
                    ->orWhere('os', 'like', $like);
            });
        }

        $rows = $query->get();

        $results = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'entity_id');
            $model = Row::string($data, 'model');

            if ($id === '') {
                continue;
            }

            $results[] = new SearchResult(
                type: 'entity',
                id: $id,
                label: $model !== '' ? $model : $id,
            );
        }

        return $results;
    }

    /**
     * @return list<SearchResult>
     */
    private function networkMatches(string $like, int $limit, bool $includeSensitive): array
    {
        if (! $includeSensitive) {
            return [];
        }

        $table = $this->config->tables()->referralStats;

        if (! $this->config->hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->select('network_id')
            ->where(function (Builder $query) use ($like): void {
                $query->where('network_id', 'like', $like)
                    ->orWhere('root_id', 'like', $like);
            })
            ->orderByDesc('size')
            ->limit($limit)
            ->get();

        $results = [];

        foreach ($rows as $row) {
            $id = Row::string(Row::toArray($row), 'network_id');

            if ($id === '') {
                continue;
            }

            $results[] = new SearchResult(
                type: 'network',
                id: $id,
                label: 'Network '.$id,
            );
        }

        return $results;
    }

    /**
     * Prefix search over the graph read model's own nodes.
     *
     * The legacy `referral_closure` table is only written by the bundled demo
     * importer; model-bound tree and directed graphs store their nodes in
     * `network_graph_nodes` / `network_graph_directed_nodes`. Searching them
     * with a `term%` prefix uses the `(graph, node_id)` unique index, so the
     * lookup stays indexed at millions of rows (a leading `%` would not).
     *
     * @return list<SearchResult>
     */
    private function graphNodeMatches(string $term, int $limit, bool $includeSensitive): array
    {
        if (! $includeSensitive) {
            return [];
        }

        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->graphNodes)) {
            return [];
        }

        $graphs = [];

        foreach ($this->graphs->all() as $definition) {
            if ($definition->kindName() === GraphKind::Tree->value) {
                $graphs[] = $definition->name;
            }
        }

        if ($graphs === []) {
            return [];
        }

        $prefix = $this->escapeLike($term).'%';

        $query = DB::table($tables->graphNodes)
            ->select('node_id', 'network_id')
            ->whereIn('graph', $graphs)
            ->where('node_id', 'like', $prefix)
            ->orderBy('node_id')
            ->limit($limit);

        $results = [];

        foreach ($query->get() as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'node_id');

            if ($id === '') {
                continue;
            }

            $network = Row::string($data, 'network_id');

            $results[] = new SearchResult(
                type: 'user',
                id: $id,
                label: 'User '.$id,
                contextId: $network === '' ? null : $network,
            );
        }

        return $results;
    }

    private function escapeLike(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }

    /**
     * @return list<SearchResult>
     */
    private function userMatches(string $like, int $limit, bool $includeSensitive): array
    {
        if (! $includeSensitive) {
            return [];
        }

        $table = $this->config->tables()->referralClosure;

        if (! $this->config->hasTable($table)) {
            return [];
        }

        $needle = strtolower(trim($like, '%'));

        $rows = DB::table($table)
            ->select('ancestor_id', 'descendant_id', 'network_id')
            ->where(function (Builder $query) use ($like): void {
                $query->where('ancestor_id', 'like', $like)
                    ->orWhere('descendant_id', 'like', $like);
            })
            ->orderBy('descendant_id')
            ->limit($limit)
            ->get();

        $results = [];
        $seen = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $ancestor = Row::string($data, 'ancestor_id');
            $descendant = Row::string($data, 'descendant_id');
            $matchesDescendant = $needle !== '' && str_contains(strtolower($descendant), $needle);
            $id = $matchesDescendant ? $descendant : $ancestor;

            if ($id === '' || isset($seen[$id])) {
                continue;
            }

            $seen[$id] = true;
            $results[] = new SearchResult(
                type: 'user',
                id: $id,
                label: 'User '.$id,
                contextId: Row::string($data, 'network_id'),
            );
        }

        return $results;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function coordinates(array $data): ?Coordinates
    {
        $x = Row::float($data, 'x');
        $y = Row::float($data, 'y');
        $z = Row::float($data, 'z');

        if ($x === null || $y === null || $z === null) {
            return null;
        }

        return new Coordinates($x, $y, $z);
    }
}
