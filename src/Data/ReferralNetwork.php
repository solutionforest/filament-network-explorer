<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class ReferralNetwork
{
    /**
     * @param  list<ReferralNode>  $nodes
     * @param  list<ReferralEdge>  $edges
     */
    public function __construct(
        public ReferralNetworkSummary $summary,
        public array $nodes = [],
        public array $edges = [],
    ) {}
}
