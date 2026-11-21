<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class ReferralNetworkSummary
{
    /**
     * @param  list<string>  $rootIds
     */
    public function __construct(
        public string $id,
        public int $size,
        public array $rootIds = [],
        public int $maxDepth = 0,
        public int $maxDirectReferrals = 0,
        public int $maxDownstreamReach = 0,
        public int $selfReferralCount = 0,
        public int $cycleCount = 0,
        public int $onEntityCount = 0,
    ) {}
}
