<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class GraphScope
{
    public function __construct(
        public ?string $tenantId = null,
        public ?string $search = null,
        public int $limit = 100,
        public int $offset = 0,
    ) {}
}
