<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Data\EntityNode;

final class NullGraphSearch implements GraphSearch
{
    public function search(string $query, int $limit, bool $includeSensitive = true): array
    {
        return [];
    }

    public function entity(string $entityId): ?EntityNode
    {
        return null;
    }

    public function revision(): string
    {
        return 'empty';
    }
}
