<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class SearchResult
{
    public function __construct(
        public string $type,
        public string $id,
        public string $label,
        public ?string $contextId = null,
    ) {}
}
