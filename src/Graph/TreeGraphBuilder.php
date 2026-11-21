<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Graph;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use SolutionForest\FilamentNetworkExplorer\Concerns\ConfiguresGraph;

/**
 * Fluent registration of a `tree` graph: every node has at most one parent.
 *
 * @see GraphManager::tree()
 */
final class TreeGraphBuilder
{
    use ConfiguresGraph;

    public function __construct(GraphManager $manager, GraphDefinition $definition)
    {
        $this->initializeBuild($manager, $definition);
    }

    /**
     * The Eloquent model that owns the parent key (for example `User::class`).
     *
     * @param  class-string<Model>  $model
     */
    public function model(string $model): static
    {
        if (! class_exists($model) || ! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Tree graph model [{$model}] must be an Eloquent model.");
        }

        /** @var class-string<Model> $model */
        return $this->apply($this->definition()->with(model: $model));
    }

    /**
     * The column holding the parent node id (for example `referred_by_id`).
     */
    public function parentKey(string $key): static
    {
        if (trim($key) === '') {
            throw new InvalidArgumentException('Tree graph parent key must not be empty.');
        }

        return $this->apply($this->definition()->with(parentKey: $key));
    }
}
