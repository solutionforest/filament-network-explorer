<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Graph;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use SolutionForest\FilamentNetworkExplorer\Concerns\ConfiguresGraph;

/**
 * Fluent registration of a `shared` graph: nodes are linked by what they share
 * and the link is weighted by how much they share (devices sharing accounts,
 * players sharing matches).
 *
 * @see GraphManager::shared()
 */
final class SharedGraphBuilder
{
    use ConfiguresGraph;

    public function __construct(GraphManager $manager, GraphDefinition $definition)
    {
        $this->initializeBuild($manager, $definition);
    }

    /**
     * Describe the pivot table that stores the memberships.
     *
     * `node` is the node column and `via` is the shared-thing column.
     */
    public function pivot(string $table, string $node, string $via): static
    {
        foreach (['table' => $table, 'node' => $node, 'via' => $via] as $label => $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException("Shared graph pivot {$label} must not be empty.");
            }
        }

        return $this->apply($this->definition()->with(
            pivotTable: $table,
            nodeKey: $node,
            viaKey: $via,
        ));
    }

    /**
     * Ignore pairs that share fewer than this many things.
     */
    public function minShared(int $minimum): static
    {
        if ($minimum < 1) {
            throw new InvalidArgumentException('Shared graph minimum must be at least 1.');
        }

        return $this->apply($this->definition()->with(minShared: $minimum));
    }

    /**
     * Optional model the pivot rows belong to.
     *
     * @param  class-string<Model>  $model
     */
    public function model(string $model): static
    {
        if (! class_exists($model) || ! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Shared graph model [{$model}] must be an Eloquent model.");
        }

        /** @var class-string<Model> $model */
        return $this->apply($this->definition()->with(model: $model));
    }
}
