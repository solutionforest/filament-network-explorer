<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Closure;
use Illuminate\Container\Container;

/**
 * Values remembered for one request or one queued job.
 *
 * Bound as a scoped instance, so Octane and queue workers start each request
 * and job empty. Long-lived objects such as the graph manager and the sources
 * it keeps must memoise here, never in their own properties, or a worker would
 * serve stale data until it restarts.
 */
final class RequestMemo
{
    /** @var array<string, mixed> */
    private array $values = [];

    public static function current(): self
    {
        return Container::getInstance()->make(self::class);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $resolve
     * @return T
     */
    public function remember(string $key, Closure $resolve): mixed
    {
        if (! array_key_exists($key, $this->values)) {
            $this->values[$key] = $resolve();
        }

        /** @var T */
        return $this->values[$key];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    public function put(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }

    public function forget(string $prefix): void
    {
        foreach (array_keys($this->values) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($this->values[$key]);
            }
        }
    }
}
