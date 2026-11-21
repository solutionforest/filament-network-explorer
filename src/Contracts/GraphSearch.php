<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use SolutionForest\FilamentNetworkExplorer\Data\EntityNode;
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
     * @param  bool  $includeSensitive  When false (client mode), implementations
     *                                  must not match raw ids, fingerprints or attribute values; only
     *                                  display-safe fields such as a model or OS label may match.
     * @return list<SearchResult>
     */
    public function search(string $query, int $limit, bool $includeSensitive = true): array;

    /**
     * Resolve a single entity, including its attribute list, for the detail panel.
     */
    public function entity(string $entityId): ?EntityNode;

    /**
     * A stable revision used to key caches and ETags for the search index.
     */
    public function revision(): string;
}
