<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * One directed edge: `fromId` follows `toId`.
 */
final readonly class FollowEdge
{
    public function __construct(
        public string $fromId,
        public string $toId,
        public bool $mutual = false,
    ) {}
}
