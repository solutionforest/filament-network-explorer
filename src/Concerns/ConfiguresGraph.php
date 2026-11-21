<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Concerns;

use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;

/**
 * Shared fluent plumbing for the graph builders.
 *
 * Every setter re-registers the immutable definition with the manager, so the
 * registration API always returns the latest definition even though callers
 * only chain the fluent builder.
 */
trait ConfiguresGraph
{
    private GraphManager $graphManager;

    private GraphDefinition $graphDefinition;

    private function initializeBuild(GraphManager $manager, GraphDefinition $definition): void
    {
        $this->graphManager = $manager;
        $this->graphDefinition = $definition;
    }

    /**
     * The definition as registered so far.
     */
    public function definition(): GraphDefinition
    {
        return $this->graphDefinition;
    }

    /**
     * Point this graph at one of the bundled read-model tables.
     *
     * Allowed values: `referral` (referral closure/stats) or `entity`
     * (entity cluster/attribute tables).
     */
    public function readModel(string $adapter): static
    {
        return $this->apply($this->graphDefinition->with(options: ['read_model' => $adapter]));
    }

    /**
     * Serve this graph live from the host's models/tables instead of the
     * precomputed read-model tables.
     *
     * Direct mode needs no rebuild and no `network_graph_*` tables. It is meant
     * for small and medium datasets; components, downstream reach and insights
     * are computed on demand (or omitted) within `direct.max_nodes` and
     * `direct.max_edges`.
     */
    public function direct(bool $enabled = true): static
    {
        return $this->apply($this->graphDefinition->with(options: [
            'source_mode' => $enabled ? 'direct' : null,
        ]));
    }

    /**
     * Attach an arbitrary option consumed by a graph source.
     */
    public function option(string $key, mixed $value): static
    {
        return $this->apply($this->graphDefinition->with(options: [$key => $value]));
    }

    private function apply(GraphDefinition $definition): static
    {
        $this->graphDefinition = $definition;
        $this->graphManager->register($definition);

        return $this;
    }
}
