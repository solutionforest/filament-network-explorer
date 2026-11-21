<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * One person in a directed graph, with the aggregates written by the rebuild.
 *
 * `moreIn` and `moreOut` are only set on ego-network payloads: they count the
 * followers or followees that were left out to keep the payload bounded.
 */
final readonly class FollowNode
{
    public function __construct(
        public string $id,
        public int $inDegree = 0,
        public int $outDegree = 0,
        public int $mutualCount = 0,
        public ?string $communityId = null,
        public ?int $hop = null,
        public int $moreIn = 0,
        public int $moreOut = 0,
    ) {}

    /**
     * The share of followed accounts that follow back, between 0 and 1.
     */
    public function followBackRate(): float
    {
        if ($this->outDegree === 0) {
            return 0.0;
        }

        return round($this->mutualCount / $this->outDegree, 4);
    }

    public function withHop(?int $hop): self
    {
        return new self(
            id: $this->id,
            inDegree: $this->inDegree,
            outDegree: $this->outDegree,
            mutualCount: $this->mutualCount,
            communityId: $this->communityId,
            hop: $hop,
            moreIn: $this->moreIn,
            moreOut: $this->moreOut,
        );
    }

    public function withOmitted(int $moreIn, int $moreOut): self
    {
        return new self(
            id: $this->id,
            inDegree: $this->inDegree,
            outDegree: $this->outDegree,
            mutualCount: $this->mutualCount,
            communityId: $this->communityId,
            hop: $this->hop,
            moreIn: $moreIn,
            moreOut: $moreOut,
        );
    }
}
