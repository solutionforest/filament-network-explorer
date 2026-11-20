<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class EntityCluster
{
    /**
     * @param  list<EntityNode>  $entities
     * @param  list<EntityLink>  $links
     */
    public function __construct(
        public string $id,
        public int $rank,
        public int $entityCount,
        public int $attributeCount,
        public int $sharedAttributeCount,
        public int $duplicateNameCount,
        public string $severity,
        public array $entities = [],
        public array $links = [],
        public ?Coordinates $center = null,
    ) {}
}
