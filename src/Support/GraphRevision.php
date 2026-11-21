<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision as GraphRevisionContract;

/**
 * Cached revision marker for the read model.
 *
 * Computing COUNT/MAX per table is done once per TTL instead of on every
 * request. Counts make deletes visible; MAX(updated_at) makes updates visible;
 * MAX(id) catches some reinsert patterns. Write paths call bump() to
 * invalidate immediately (the demo importer does).
 *
 * Revisions are tracked per graph, with a global marker for importers that are
 * not graph-aware.
 */
final class GraphRevision implements GraphRevisionContract
{
    public function __construct(
        private readonly CacheFactory $cache,
        private readonly NetworkExplorerConfig $config,
    ) {}

    public function forGraph(string $graph, string ...$tables): string
    {
        $tables = $this->normalize($tables);

        $key = $this->key('revision:graph:'.$graph.':'.$this->generation('global').':'.$this->generation('graph:'.$graph).':'.md5(implode('|', $tables)));
        $cached = $this->repository()->get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $parts = [];

        foreach ($tables as $table) {
            $parts[] = $this->tableSignature($table);
        }

        $revision = md5('graph|'.$graph.'|'.$this->generation('global').'|'.$this->generation('graph:'.$graph).'|'.implode('|', $parts));

        $this->repository()->put($key, $revision, $this->config->revisionTtl());

        return $revision;
    }

    public function forTables(string ...$tables): string
    {
        $tables = $this->normalize($tables);

        $key = $this->key('revision:tables:'.$this->generation('global').':'.md5(implode('|', $tables)));
        $cached = $this->repository()->get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $parts = [];

        foreach ($tables as $table) {
            $parts[] = $this->tableSignature($table);
        }

        $revision = md5('tables|'.$this->generation('global').'|'.implode('|', $parts));

        $this->repository()->put($key, $revision, $this->config->revisionTtl());

        return $revision;
    }

    public function bump(?string $graph = null): void
    {
        $now = (string) microtime(true);

        if ($graph === null) {
            $this->repository()->put($this->key('revision-generation'), $now, 3600);

            return;
        }

        $this->repository()->put($this->key('revision-generation:graph:'.$graph), $now, 3600);
    }

    /**
     * @param  array<array-key, string>  $tables
     * @return list<string>
     */
    private function normalize(array $tables): array
    {
        $tables = array_values(array_unique($tables));
        sort($tables);

        return $tables;
    }

    private function generation(string $scope): string
    {
        $key = $scope === 'global'
            ? 'revision-generation'
            : 'revision-generation:'.$scope;

        $generation = $this->repository()->get($this->key($key));

        return is_string($generation) && $generation !== '' ? $generation : '1';
    }

    private function tableSignature(string $table): string
    {
        if (! Schema::hasTable($table)) {
            return $table.':missing';
        }

        $count = DB::table($table)->count();
        $maxUpdatedAt = DB::table($table)->max('updated_at');
        $maxId = DB::table($table)->max('id');

        return $table.':'.$count.':'.$this->scalar($maxUpdatedAt).':'.$this->scalar($maxId);
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : 'null';
    }

    private function repository(): Repository
    {
        $store = $this->config->cacheStore();

        return $store === null ? $this->cache->store() : $this->cache->store($store);
    }

    private function key(string $key): string
    {
        return $this->config->cachePrefix().':'.$key;
    }
}
