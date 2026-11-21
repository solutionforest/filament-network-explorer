<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Activity;

/**
 * A registered activity stream: who (`actor`) did what (`item`) and when.
 *
 * For example reward redemptions: the actor is the user, the item is the
 * reward, and `occurred` is the redemption time.
 */
final readonly class ActivityDefinition
{
    /**
     * @param  list<string>  $graphs  graphs whose quick look shows this activity
     */
    public function __construct(
        public string $name,
        public string $label = '',
        public string $table = '',
        public string $actorKey = 'user_id',
        public string $itemKey = 'item_id',
        public string $occurredKey = 'created_at',
        public ?string $quantityKey = null,
        public ?string $labelTable = null,
        public string $labelKey = 'id',
        public string $labelColumn = 'name',
        public array $graphs = [],
    ) {}

    /**
     * @param  list<string>|null  $graphs
     */
    public function with(
        ?string $label = null,
        ?string $table = null,
        ?string $actorKey = null,
        ?string $itemKey = null,
        ?string $occurredKey = null,
        ?string $quantityKey = null,
        ?string $labelTable = null,
        ?string $labelKey = null,
        ?string $labelColumn = null,
        ?array $graphs = null,
    ): self {
        return new self(
            name: $this->name,
            label: $label ?? $this->label,
            table: $table ?? $this->table,
            actorKey: $actorKey ?? $this->actorKey,
            itemKey: $itemKey ?? $this->itemKey,
            occurredKey: $occurredKey ?? $this->occurredKey,
            quantityKey: $quantityKey ?? $this->quantityKey,
            labelTable: $labelTable ?? $this->labelTable,
            labelKey: $labelKey ?? $this->labelKey,
            labelColumn: $labelColumn ?? $this->labelColumn,
            graphs: $graphs ?? $this->graphs,
        );
    }

    public function title(): string
    {
        return $this->label !== '' ? $this->label : ucfirst(str_replace(['-', '_'], ' ', $this->name));
    }
}
