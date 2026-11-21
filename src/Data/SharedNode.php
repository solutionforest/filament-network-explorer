<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * One node in a `shared` graph.
 *
 * `sharedCount` is the number of things the node took part in (matches played,
 * devices used). `partnerCount` is the number of distinct nodes it shares
 * something with, and `repeatPartnerCount` counts partners it met more than
 * once.
 */
final readonly class SharedNode
{
    public function __construct(
        public string $id,
        public int $sharedCount = 0,
        public int $partnerCount = 0,
        public int $repeatPartnerCount = 0,
        public ?string $groupId = null,
    ) {}

    /**
     * How many of this node's partners it met only once.
     */
    public function oneOffPartnerCount(): int
    {
        return max(0, $this->partnerCount - $this->repeatPartnerCount);
    }
}
