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
     * The pivot column holding the time of the shared event, used by the
     * optional time window. Defaults to `created_at` when the column exists.
     */
    public function occurredKey(string $key): static
    {
        if (trim($key) === '') {
            throw new InvalidArgumentException('Shared graph occurred key must not be empty.');
        }

        return $this->apply($this->definition()->with(options: ['occurred_key' => $key]));
    }

    /**
     * Only pair nodes that shared something inside the last N days.
     */
    public function windowDays(int $days): static
    {
        if ($days < 1) {
            throw new InvalidArgumentException('Shared graph window must be at least 1 day.');
        }

        return $this->apply($this->definition()->with(options: ['window_days' => $days]));
    }

    /**
     * Another shared graph used for the "also on a shared device" insight.
     *
     * The overlap is computed against that graph's node ids, so both graphs
     * must use the same identifier space (for example both keyed by user id).
     */
    public function overlapGraph(string $graph): static
    {
        if (trim($graph) === '') {
            throw new InvalidArgumentException('Shared graph overlap graph must not be empty.');
        }

        return $this->apply($this->definition()->with(options: ['overlap_graph' => $graph]));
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
