<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Graph;

use SolutionForest\FilamentNetworkExplorer\Concerns\ConfiguresGraph;

/**
 * Fluent registration of an application-defined graph kind.
 *
 * Define the graph with `GraphManager::define('timeline', 'history')` and bind
 * a source for the kind with `GraphManager::extend('timeline', ...)`.
 */
final class CustomGraphBuilder
{
    use ConfiguresGraph;

    public function __construct(GraphManager $manager, GraphDefinition $definition)
    {
        $this->initializeBuild($manager, $definition);
    }
}
