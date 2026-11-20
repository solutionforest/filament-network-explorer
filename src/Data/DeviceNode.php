<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

final readonly class DeviceNode
{
    /**
     * @param  list<string>  $accounts
     */
    public function __construct(
        public string $id,
        public string $fingerprint,
        public string $model,
        public string $os,
        public int $accountCount,
        public array $accounts = [],
        public ?Coordinates $position = null,
        public bool $identifiersRedacted = false,
    ) {}
}
