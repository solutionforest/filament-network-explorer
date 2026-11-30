<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class ReferralNode
{
    public function __construct(
        public string $id,
        public ?int $depth = null,
        public int $directReferrals = 0,
        public int $downstreamReach = 0,
        public bool $onSharedEntity = false,
        public bool $selfReferral = false,
        public ?string $selfReason = null,
        public bool $inCycle = false,
        public ?Coordinates $position = null,
        public bool $identifiersRedacted = false,
    ) {}
}
