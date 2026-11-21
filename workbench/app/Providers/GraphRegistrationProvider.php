<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Illuminate\Support\ServiceProvider;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;

/**
 * Registers the demo `follows` graph for the workbench app.
 */
final class GraphRegistrationProvider extends ServiceProvider
{
    public function boot(): void
    {
        NetworkGraph::directed('follows')
            ->pivot('follows', from: 'follower_id', to: 'followee_id')
            ->occurredKey('created_at');
    }
}
