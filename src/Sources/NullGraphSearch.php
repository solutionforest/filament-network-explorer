<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Data\DeviceNode;

final class NullGraphSearch implements GraphSearch
{
    public function search(string $query, int $limit): array
    {
        return [];
    }

    public function device(string $deviceId): ?DeviceNode
    {
        return null;
    }

    public function revision(): string
    {
        return 'empty';
    }
}
