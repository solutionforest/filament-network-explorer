<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * The identity of a cached graph payload.
 *
 * `panel` and `tenant` are part of the key so two panels, or two tenants of the
 * same panel, never share a payload. `revision` is the dataset marker, so a
 * rebuild makes old entries unreachable without an explicit purge.
 */
final readonly class GraphCacheKey
{
    public function __construct(
        public string $graph,
        public string $variant,
        public string $revision,
        public string $panel = 'default',
        public string $tenant = 'none',
    ) {}

    public static function for(
        string $graph,
        string $variant,
        string $revision,
        string $panel = 'default',
        string $tenant = 'none',
    ): self {
        return new self($graph, $variant, $revision, $panel, $tenant);
    }

    public function toString(): string
    {
        return implode(':', [
            $this->panel,
            $this->tenant,
            $this->graph,
            $this->variant,
            $this->revision,
        ]);
    }

    /**
     * One tag per graph. The package deliberately does not use a shared tag for
     * every graph, because flushing a shared tag would throw away unrelated
     * payloads too.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        return [$this->graphTag()];
    }

    public function graphTag(): string
    {
        return 'graph:'.$this->graph;
    }
}
