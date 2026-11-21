<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cached revision marker for the read model.
 *
 * Computing COUNT/MAX per table is done once per TTL instead of on every
 * request. Counts make deletes visible; MAX(updated_at) makes updates visible;
 * MAX(id) catches some reinsert patterns. Write paths call bump() to
 * invalidate immediately (the demo importer does).
 */
final class GraphRevision
{
    public function __construct(
        private readonly CacheFactory $cache,
        private readonly NetworkExplorerConfig $config,
    ) {}

    public function forTables(string ...$tables): string
    {
        $tables = array_values(array_unique($tables));
        sort($tables);

        $key = $this->key('revision:'.$this->generation().':'.md5(implode('|', $tables)));
        $cached = $this->repository()->get($key);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $parts = [];

        foreach ($tables as $table) {
            $parts[] = $this->tableSignature($table);
        }

        $revision = md5(implode('|', $parts));

        $this->repository()->put($key, $revision, $this->config->revisionTtl());

        return $revision;
    }

    public function bump(): void
    {
        $this->repository()->put(
            $this->key('revision-generation'),
            (string) microtime(true),
            3600,
        );
    }

    private function generation(): string
    {
        $generation = $this->repository()->get($this->key('revision-generation'));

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
