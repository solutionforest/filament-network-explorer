<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class Coordinates
{
    public function __construct(
        public float $x,
        public float $y,
        public float $z,
    ) {}
}
