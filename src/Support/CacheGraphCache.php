<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use DateTimeInterface;
use Illuminate\Cache\TaggableStore;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Cache\Store;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Data\GraphCacheKey;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;

/**
 * Laravel-cache backed payload cache.
 *
 * The instance holds only request-scoped dependencies, so it is safe to keep
 * as a singleton under Laravel Octane. Stores that support tags get one tag per
 * graph, which lets `forgetGraph()` reclaim memory after a rebuild.
 */
final class CacheGraphCache implements GraphCache
{
    public function __construct(
        private readonly CacheFactory $cache,
        private readonly NetworkExplorerConfig $config,
    ) {}

    public function get(GraphCacheKey $key): ?GraphPayload
    {
        $cached = $this->repository($key->graph)->get($this->key($key));

        if (! is_array($cached)) {
            return null;
        }

        $revision = $cached['revision'] ?? null;
        $etag = $cached['etag'] ?? null;
        $data = $cached['data'] ?? null;

        if (! is_string($revision) || ! is_string($etag) || ! is_array($data)) {
            return null;
        }

        /** @var array<string, mixed> $data */
        return new GraphPayload($revision, $etag, $data);
    }

    public function put(GraphCacheKey $key, GraphPayload $payload, DateTimeInterface|int|null $ttl = null): void
    {
        $this->repository($key->graph)->put(
            $this->key($key),
            $payload->toArray(),
            $ttl ?? $this->config->cacheTtl(),
        );
    }

    public function forget(GraphCacheKey $key): void
    {
        $this->repository($key->graph)->forget($this->key($key));
    }

    public function forgetGraph(string $graph): void
    {
        if (! $this->supportsTags()) {
            return;
        }

        $this->repository($graph)->flush();
    }

    public function supportsTags(): bool
    {
        return $this->store() instanceof TaggableStore;
    }

    private function store(): Store
    {
        $store = $this->config->cacheStore();

        $repository = $store === null ? $this->cache->store() : $this->cache->store($store);

        return $repository->getStore();
    }

    private function repository(?string $graph = null): Repository
    {
        $store = $this->config->cacheStore();
        $repository = $store === null ? $this->cache->store() : $this->cache->store($store);

        if ($graph !== null && $this->supportsTags()) {
            return $repository->tags(['graph:'.$graph]);
        }

        return $repository;
    }

    private function key(GraphCacheKey $key): string
    {
        return $this->config->cachePrefix().':'.$key->toString();
    }
}
