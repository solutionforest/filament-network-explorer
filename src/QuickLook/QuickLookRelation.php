<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\QuickLook;

/**
 * One neighbour in a quick look.
 *
 * `type` is `parent` / `child` (tree), `follows` / `follower` (directed) or
 * `partner` (shared). `weight` is the downstream reach of a child, or how
 * many things two shared nodes have in common.
 */
final readonly class QuickLookRelation
{
    public function __construct(
        public string $id,
        public string $type,
        public int $weight = 0,
        public bool $mutual = false,
    ) {}
}
