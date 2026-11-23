<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Facades;

use Illuminate\Support\Facades\Facade;
use SolutionForest\FilamentNetworkExplorer\Activity\ActivityBuilder;
use SolutionForest\FilamentNetworkExplorer\Activity\ActivityDefinition;
use SolutionForest\FilamentNetworkExplorer\Contracts\FollowGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Graph\CustomGraphBuilder;
use SolutionForest\FilamentNetworkExplorer\Graph\DirectedGraphBuilder;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Graph\SharedGraphBuilder;
use SolutionForest\FilamentNetworkExplorer\Graph\TreeGraphBuilder;
use SolutionForest\FilamentNetworkExplorer\Nodes\NodeBuilder;
use SolutionForest\FilamentNetworkExplorer\Nodes\NodeCatalog;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook;

/**
 * Public registration API for network graphs.
 *
 * @method static TreeGraphBuilder tree(string $name)
 * @method static DirectedGraphBuilder directed(string $name)
 * @method static SharedGraphBuilder shared(string $name)
 * @method static CustomGraphBuilder define(string $kind, string $name)
 * @method static void extend(string $kind, \Closure(GraphDefinition): GraphSource $factory)
 * @method static void registerSource(string $graph, GraphSource $source)
 * @method static void register(GraphDefinition $definition)
 * @method static bool has(string $name)
 * @method static GraphDefinition get(string $name)
 * @method static list<GraphDefinition> all()
 * @method static list<string> names()
 * @method static GraphSource source(string $graph)
 * @method static string revision(string $graph)
 * @method static string revisionFor(string ...$graphs)
 * @method static ReferralGraphSource referralSource()
 * @method static FollowGraphSource followSource(?string $name = null)
 * @method static NodeBuilder nodes(string $model)
 * @method static NodeCatalog nodeCatalog()
 * @method static GraphRebuildResult rebuild(string $graph, bool $full = false)
 * @method static GraphCache cache()
 * @method static ActivityBuilder activity(string $name)
 * @method static list<ActivityDefinition> activities()
 * @method static QuickLook|null quickLook(string $graph, string $node, int $limit = 12)
 *
 * @see GraphManager
 */
final class NetworkGraph extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return GraphManager::class;
    }
}
