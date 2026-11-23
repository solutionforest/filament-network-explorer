<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Nodes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use SolutionForest\FilamentNetworkExplorer\Support\Like;
use SolutionForest\FilamentNetworkExplorer\Support\RequestMemo;

/**
 * Display names and column search for the people a graph draws.
 *
 * One model can name every graph whose nodes are its keys. The id is always
 * searchable. Extra columns are a bounded contains match.
 *
 * ponytail: extra columns use LIKE %term% with a limit. Add an index on a
 * searched column when that table is large.
 */
final class NodeCatalog
{
    private const MEMO = 'node-label:';

    /** @var array<class-string<Model>, array{format: string, search: list<string>}> */
    private array $records = [];

    /**
     * @param  class-string<Model>  $model
     * @param  list<string>  $search
     */
    public function register(string $model, string $format, array $search): void
    {
        if (! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Node model [{$model}] must be an Eloquent model.");
        }

        $format = trim($format);

        if ($format === '') {
            throw new InvalidArgumentException('Node label format must not be empty.');
        }

        $columns = [];

        foreach ($search as $column) {
            if (! self::isColumn($column) || $column === (new $model)->getKeyName()) {
                continue;
            }

            $columns[$column] = $column;
        }

        $this->records[$model] = [
            'format' => $format,
            'search' => array_values($columns),
        ];
        RequestMemo::current()->forget(self::MEMO);
    }

    public function isEmpty(): bool
    {
        return $this->records === [];
    }

    /**
     * Columns registered with `search()`, in registration order. The id is separate.
     *
     * @return list<string>
     */
    public function searchColumns(): array
    {
        $columns = [];

        foreach ($this->records as $record) {
            foreach ($record['search'] as $column) {
                $columns[$column] = $column;
            }
        }

        return array_values($columns);
    }

    public function label(string $id): ?string
    {
        return $this->labels([$id])[$id] ?? null;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function labels(array $ids): array
    {
        $missing = [];

        foreach ($ids as $id) {
            $id = trim((string) $id);

            if ($id !== '' && ! $this->isCached($id)) {
                $missing[$id] = $id;
            }
        }

        if ($missing !== [] && $this->records !== []) {
            $this->load(array_values($missing));
        }

        $labels = [];

        foreach ($ids as $id) {
            $id = trim((string) $id);
            $label = $this->cached($id);

            if ($label !== null && $label !== '') {
                $labels[$id] = $label;
            }
        }

        return $labels;
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public function search(string $term, int $limit): array
    {
        $term = trim($term);
        $limit = max(1, min(100, $limit));

        if ($term === '' || $this->records === []) {
            return [];
        }

        $matches = [];

        foreach ($this->records as $model => $record) {
            /** @var Model $instance */
            $instance = new $model;
            $key = $instance->getKeyName();
            $columns = $this->columns($instance, $record['format'], $record['search']);
            $searchable = array_values(array_intersect($record['search'], $columns));

            $query = $instance->newQuery()->limit($limit);
            $query->where(function (Builder $builder) use ($term, $key, $searchable): void {
                Like::where($builder, $key, Like::prefix($term));

                foreach ($searchable as $column) {
                    Like::orWhere($builder, $column, Like::contains($term));
                }
            });

            foreach ($query->get(array_values(array_unique([$key, ...$columns]))) as $row) {
                $id = self::scalar($row->getAttribute($key));

                if ($id === '' || isset($matches[$id])) {
                    continue;
                }

                $label = $this->format($record['format'], $key, $row);
                $matches[$id] = ['id' => $id, 'label' => $label !== '' ? $label : $id];
                $this->cache($id, $matches[$id]['label']);

                if (count($matches) >= $limit) {
                    return array_values($matches);
                }
            }
        }

        return array_values($matches);
    }

    /**
     * Add a `labels` map for node ids already in a graph payload.
     *
     * Search and entity-map payloads are left alone: their ids are not people.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function apply(array $data): array
    {
        if ($this->records === [] || isset($data['entity_map']) || isset($data['results'])) {
            return $data;
        }

        if (($data['redact_identifiers'] ?? false) === true) {
            return $data;
        }

        $labels = $this->labels(self::ids($data));

        if ($labels === []) {
            return $data;
        }

        $existing = is_array($data['labels'] ?? null) ? $data['labels'] : [];
        // `+` keeps the id keys. Array spread would renumber them.
        $data['labels'] = $labels + $existing;

        return $data;
    }

    public function revision(): string
    {
        $parts = [];

        foreach ($this->records as $model => $record) {
            $parts[] = $model.'|'.$record['format'].'|'.implode(',', $record['search']);
            /** @var Model $instance */
            $instance = new $model;

            if (Schema::hasColumn($instance->getTable(), 'updated_at')) {
                $parts[] = self::scalar($instance->newQuery()->max('updated_at'));
            }
        }

        return md5(implode("\n", $parts));
    }

    /**
     * @param  list<string>  $ids
     */
    private function load(array $ids): void
    {
        foreach ($ids as $id) {
            $this->cache($id, null);
        }

        foreach ($this->records as $model => $record) {
            /** @var Model $instance */
            $instance = new $model;
            $key = $instance->getKeyName();
            $columns = $this->columns($instance, $record['format'], $record['search']);

            $rows = $instance->newQuery()
                ->whereIn($key, $ids)
                ->get(array_values(array_unique([$key, ...$columns])));

            foreach ($rows as $row) {
                $id = self::scalar($row->getAttribute($key));
                $label = $this->format($record['format'], $key, $row);
                $this->cache($id, $label !== '' ? $label : $id);
            }
        }
    }

    /**
     * @param  list<string>  $search
     * @return list<string>
     */
    private function columns(Model $model, string $format, array $search): array
    {
        $table = $model->getTable();
        $columns = [];

        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $format, $placeholders);

        foreach ([...$placeholders[1], ...$search] as $column) {
            if ($column !== $model->getKeyName() && self::isColumn($column) && Schema::hasColumn($table, $column)) {
                $columns[$column] = $column;
            }
        }

        return array_values($columns);
    }

    /**
     * Names are remembered for one request only. This catalog lives in the
     * graph manager, which Octane and queue workers keep, so a renamed person
     * shows the new name on the next request.
     */
    private function cache(string $id, ?string $label): void
    {
        RequestMemo::current()->put(self::MEMO.$id, $label);
    }

    private function isCached(string $id): bool
    {
        return RequestMemo::current()->has(self::MEMO.$id);
    }

    private function cached(string $id): ?string
    {
        $label = RequestMemo::current()->get(self::MEMO.$id);

        return is_string($label) ? $label : null;
    }

    private function format(string $format, string $key, Model $row): string
    {
        $label = preg_replace_callback(
            '/\{([A-Za-z_][A-Za-z0-9_]*)\}/',
            static function (array $match) use ($key, $row): string {
                $column = $match[1] === 'id' ? $key : $match[1];
                $value = $row->getAttribute($column);

                return is_scalar($value) ? (string) $value : '';
            },
            $format,
        );
        $label = str_replace('()', '', (string) $label);
        $label = preg_replace('/\s{2,}/', ' ', $label) ?? $label;

        return trim($label);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    private static function ids(array $data, ?string $key = null): array
    {
        $ids = [];
        $personKeys = ['id', 'root', 'a', 'b', 'partner'];

        if (in_array($key, ['members', 'roots'], true) && array_is_list($data)) {
            foreach ($data as $item) {
                if (is_string($item) || is_int($item)) {
                    $ids[] = trim((string) $item);
                }
            }
        }

        foreach ($data as $childKey => $child) {
            $name = is_string($childKey) ? $childKey : null;

            if ($name !== null && in_array($name, $personKeys, true) && (is_string($child) || is_int($child))) {
                $ids[] = trim((string) $child);
            }

            if (is_array($child)) {
                $ids = [...$ids, ...self::ids($child, $name)];
            }
        }

        return array_values(array_filter($ids, static fn (string $id): bool => $id !== ''));
    }

    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function isColumn(string $column): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) === 1;
    }
}
