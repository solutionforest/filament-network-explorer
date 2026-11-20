<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class DeviceCluster
{
    /**
     * @param  list<DeviceNode>  $devices
     * @param  list<DeviceLink>  $links
     */
    public function __construct(
        public string $id,
        public int $rank,
        public int $deviceCount,
        public int $accountCount,
        public int $sharedAccountCount,
        public int $duplicateNameCount,
        public string $severity,
        public array $devices = [],
        public array $links = [],
        public ?Coordinates $center = null,
    ) {}
}
