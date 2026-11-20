<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use DateTimeInterface;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;

/**
 * Laravel-cache backed payload cache.
 *
 * The instance holds only request-scoped dependencies, so it is safe to keep
 * as a singleton under Laravel Octane.
 */
final class CacheGraphCache implements GraphCache
{
    public function __construct(
        private readonly CacheFactory $cache,
        private readonly NetworkExplorerConfig $config,
    ) {}

    public function get(string $key): ?GraphPayload
    {
        $cached = $this->repository()->get($this->key($key));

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

    public function put(string $key, GraphPayload $payload, DateTimeInterface|int|null $ttl = null): void
    {
        $this->repository()->put(
            $this->key($key),
            $payload->toArray(),
            $ttl ?? $this->config->cacheTtl(),
        );
    }

    public function forget(string $key): void
    {
        $this->repository()->forget($this->key($key));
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
