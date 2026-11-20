<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * A cached, revision-stamped graph payload.
 *
 * Milestone 1 keeps the payload shape intentionally loose so the contracts can
 * be frozen before the typed endpoint DTOs land. Later milestones replace the
 * `data` array with dedicated payload objects.
 */
final readonly class GraphPayload
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $revision,
        public string $etag,
        public array $data,
    ) {}

    /**
     * @return array{revision: string, etag: string, data: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'revision' => $this->revision,
            'etag' => $this->etag,
            'data' => $this->data,
        ];
    }
}
