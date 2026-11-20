<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class ReferralEdge
{
    public function __construct(
        public string $referrerId,
        public string $inviteeId,
        public bool $inviteeIsSelfReferral = false,
    ) {}
}
