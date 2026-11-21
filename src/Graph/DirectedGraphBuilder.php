<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Graph;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use SolutionForest\FilamentNetworkExplorer\Concerns\ConfiguresGraph;

/**
 * Fluent registration of a `directed` graph: many-to-many, direction matters,
 * cycles are allowed (for example `follows`).
 *
 * @see GraphManager::directed()
 */
final class DirectedGraphBuilder
{
    use ConfiguresGraph;

    public function __construct(GraphManager $manager, GraphDefinition $definition)
    {
        $this->initializeBuild($manager, $definition);
    }

    /**
     * Describe the pivot table that stores the edges.
     *
     * `from` is the origin column, `to` the destination column.
     */
    public function pivot(string $table, string $from, string $to): static
    {
        foreach (['table' => $table, 'from' => $from, 'to' => $to] as $label => $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException("Directed graph pivot {$label} must not be empty.");
            }
        }

        if ($from === $to) {
            throw new InvalidArgumentException('Directed graph pivot columns must be different.');
        }

        return $this->apply($this->definition()->with(
            pivotTable: $table,
            pivotFrom: $from,
            pivotTo: $to,
        ));
    }

    /**
     * Optional model the pivot rows belong to.
     *
     * @param  class-string<Model>  $model
     */
    public function model(string $model): static
    {
        if (! class_exists($model) || ! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Directed graph model [{$model}] must be an Eloquent model.");
        }

        /** @var class-string<Model> $model */
        return $this->apply($this->definition()->with(model: $model));
    }
}
