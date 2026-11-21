<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use DateTimeInterface;
use SolutionForest\FilamentNetworkExplorer\Data\GraphCacheKey;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;

/**
 * Payload cache abstraction.
 *
 * Implementations must be stateless between requests (Laravel Octane safe) and
 * must not hold mutable static state. Keys are built with `GraphCacheKey` so
 * the panel, tenant, graph and revision are always part of the identity.
 */
interface GraphCache
{
    public function get(GraphCacheKey $key): ?GraphPayload;

    public function put(GraphCacheKey $key, GraphPayload $payload, DateTimeInterface|int|null $ttl = null): void;

    public function forget(GraphCacheKey $key): void;

    /**
     * Drop every payload cached for one graph. When the configured store
     * supports tags this flushes them; otherwise stale entries simply become
     * unreachable through the bumped revision.
     */
    public function forgetGraph(string $graph): void;

    /**
     * Whether the configured cache store can tag entries, which lets
     * `forgetGraph()` reclaim memory eagerly.
     */
    public function supportsTags(): bool;
}
