<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\QuickLook;

use SolutionForest\FilamentNetworkExplorer\Activity\ActivityReport;

/**
 * A one-node summary: key numbers, the nearest relationships and the node's
 * activity per year. Built from the read model only, so it is cheap enough
 * for a table row action or a dashboard widget.
 */
final readonly class QuickLook
{
    /**
     * @param  array<string, int|string|bool>  $stats  label => value
     * @param  list<QuickLookRelation>  $relations
     * @param  list<ActivityReport>  $activity
     */
    public function __construct(
        public string $graph,
        public string $kind,
        public string $nodeId,
        public ?string $groupId,
        public array $stats,
        public array $relations,
        public int $moreRelations = 0,
        public array $activity = [],
    ) {}

    /**
     * @return list<QuickLookRelation>
     */
    public function relationsOfType(string $type): array
    {
        return array_values(array_filter($this->relations, static fn (QuickLookRelation $relation): bool => $relation->type === $type));
    }

    /**
     * @param  list<ActivityReport>  $activity
     */
    public function withActivity(array $activity): self
    {
        return new self($this->graph, $this->kind, $this->nodeId, $this->groupId, $this->stats, $this->relations, $this->moreRelations, $activity);
    }
}
