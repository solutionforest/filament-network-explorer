<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use DateTimeInterface;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;

/**
 * Payload cache abstraction.
 *
 * Implementations must be stateless between requests (Laravel Octane safe) and
 * must not hold mutable static state.
 */
interface GraphCache
{
    public function get(string $key): ?GraphPayload;

    public function put(string $key, GraphPayload $payload, DateTimeInterface|int|null $ttl = null): void;

    public function forget(string $key): void;
}
