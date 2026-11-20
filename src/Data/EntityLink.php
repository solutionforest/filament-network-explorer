<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class EntityLink
{
    public function __construct(
        public string $entityA,
        public string $entityB,
        public int $weight,
    ) {}
}
