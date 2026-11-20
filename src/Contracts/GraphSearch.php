<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use SolutionForest\FilamentNetworkExplorer\Data\DeviceNode;
use SolutionForest\FilamentNetworkExplorer\Data\SearchResult;

/**
 * Server-side lookup used by the explorer search box.
 *
 * Implementations should use indexed queries and a bounded limit; the search
 * must never load a full graph to filter it in PHP.
 */
interface GraphSearch
{
    /**
     * @return list<SearchResult>
     */
    public function search(string $query, int $limit): array;

    /**
     * Resolve a single device, including its account list, for the detail panel.
     */
    public function device(string $deviceId): ?DeviceNode;

    /**
     * A stable revision used to key caches and ETags for the search index.
     */
    public function revision(): string;
}
