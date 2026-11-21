<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Graph;

use Illuminate\Database\Eloquent\Model;

/**
 * An immutable description of one registered graph.
 *
 * Only keys that apply to the graph kind are populated. Later stages read the
 * definition from the manager instead of hard-coding table or column names.
 */
final readonly class GraphDefinition
{
    /**
     * @param  class-string<Model>|null  $model
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $name,
        public GraphKind|string $kind,
        public ?string $model = null,
        public ?string $parentKey = null,
        public ?string $pivotTable = null,
        public ?string $pivotFrom = null,
        public ?string $pivotTo = null,
        public ?string $nodeKey = null,
        public ?string $viaKey = null,
        public int $minShared = 1,
        public array $options = [],
    ) {}

    /**
     * Return a copy with the given values replaced.
     *
     * @param  class-string<Model>|null  $model
     * @param  array<string, mixed>  $options
     */
    public function with(
        ?string $model = null,
        ?string $parentKey = null,
        ?string $pivotTable = null,
        ?string $pivotFrom = null,
        ?string $pivotTo = null,
        ?string $nodeKey = null,
        ?string $viaKey = null,
        ?int $minShared = null,
        ?array $options = null,
    ): self {
        return new self(
            name: $this->name,
            kind: $this->kind,
            model: $model ?? $this->model,
            parentKey: $parentKey ?? $this->parentKey,
            pivotTable: $pivotTable ?? $this->pivotTable,
            pivotFrom: $pivotFrom ?? $this->pivotFrom,
            pivotTo: $pivotTo ?? $this->pivotTo,
            nodeKey: $nodeKey ?? $this->nodeKey,
            viaKey: $viaKey ?? $this->viaKey,
            minShared: $minShared ?? $this->minShared,
            options: $options === null ? $this->options : [...$this->options, ...$options],
        );
    }

    /**
     * The kind identifier, whether it is one of the built-in kinds or a custom
     * kind registered through `GraphManager::extend()`.
     */
    public function kindName(): string
    {
        return $this->kind instanceof GraphKind ? $this->kind->value : $this->kind;
    }

    public function option(string $key): mixed
    {
        return $this->options[$key] ?? null;
    }

    public function stringOption(string $key): ?string
    {
        $value = $this->option($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * A serialisable description used by events, commands and tests.
     *
     * @return array{name: string, kind: string, model: class-string<Model>|null, parent_key: string|null, pivot: array{table: string|null, from: string|null, to: string|null, node: string|null, via: string|null}, min_shared: int, options: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'kind' => $this->kindName(),
            'model' => $this->model,
            'parent_key' => $this->parentKey,
            'pivot' => [
                'table' => $this->pivotTable,
                'from' => $this->pivotFrom,
                'to' => $this->pivotTo,
                'node' => $this->nodeKey,
                'via' => $this->viaKey,
            ],
            'min_shared' => $this->minShared,
            'options' => $this->options,
        ];
    }
}
