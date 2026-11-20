<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class DeviceLink
{
    public function __construct(
        public string $deviceA,
        public string $deviceB,
        public int $weight,
    ) {}
}
