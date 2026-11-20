<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class EntityNode
{
    /**
     * @param  list<string>  $attributes
     */
    public function __construct(
        public string $id,
        public string $fingerprint,
        public string $model,
        public string $os,
        public int $attributeCount,
        public array $attributes = [],
        public ?Coordinates $position = null,
        public bool $identifiersRedacted = false,
    ) {}
}
