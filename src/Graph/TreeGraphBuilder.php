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

    /**
     * The column holding the signup time, used by the timing insights.
     * Defaults to `created_at` when the column exists.
     */
    public function signupKey(string $key): static
    {
        if (trim($key) === '') {
            throw new InvalidArgumentException('Tree graph signup key must not be empty.');
        }

        return $this->apply($this->definition()->with(options: ['signup_key' => $key]));
    }

    /**
     * A 1/0 column that marks a node as a self-referral without making it its own parent.
     */
    public function selfKey(string $key): static
    {
        if (trim($key) === '') {
            throw new InvalidArgumentException('Tree graph self key must not be empty.');
        }

        return $this->apply($this->definition()->with(options: ['self_key' => $key]));
    }

    /**
     * A text column shown as the reason a node is a self-referral.
     */
    public function selfReasonKey(string $key): static
    {
        if (trim($key) === '') {
            throw new InvalidArgumentException('Tree graph self reason key must not be empty.');
        }

        return $this->apply($this->definition()->with(options: ['self_reason_key' => $key]));
    }
}
