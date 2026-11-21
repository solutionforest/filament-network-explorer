<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * A bounded k-hop neighbourhood around one person.
 *
 * `nodes` and `edges` only ever contain the sampled subgraph. The omitted
 * counts tell the UI how many followers, followees or nodes were left out so
 * it can show "+N more" instead of pretending the picture is complete.
 */
final readonly class EgoNetwork
{
    /**
     * @param  list<FollowNode>  $nodes
     * @param  list<FollowEdge>  $edges
     */
    public function __construct(
        public string $rootId,
        public int $hops = 2,
        public array $nodes = [],
        public array $edges = [],
        public bool $truncated = false,
        public int $omittedNodes = 0,
        public int $omittedEdges = 0,
    ) {}
}
