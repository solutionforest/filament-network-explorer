<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Graph;

use Closure;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use SolutionForest\FilamentNetworkExplorer\Activity\ActivityBuilder;
use SolutionForest\FilamentNetworkExplorer\Activity\ActivityDefinition;
use SolutionForest\FilamentNetworkExplorer\Contracts\FollowGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\SharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphRebuildResult;
use SolutionForest\FilamentNetworkExplorer\Events\GraphRebuilt;
use SolutionForest\FilamentNetworkExplorer\Nodes\NodeBuilder;
use SolutionForest\FilamentNetworkExplorer\Nodes\NodeCatalog;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookService;
use SolutionForest\FilamentNetworkExplorer\Sources\DirectDirectedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\DirectedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\DirectSharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\DirectTreeGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\ModelTreeGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\NullGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\PivotSharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelGraphSource;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\NullSharedGraphSource;

/**
 * Registry and driver manager for named graphs.
 *
 * The manager is the single source of truth for graph definitions. It follows
 * Laravel's manager pattern: definitions are registered once (usually in a
 * service provider) and resolved by name at runtime.
 */
final class GraphManager
{
    /** @var array<string, GraphDefinition> */
    private array $graphs = [];

    /** @var array<string, GraphSource> */
    private array $sources = [];

    /** @var array<string, Closure(GraphDefinition): GraphSource> */
    private array $extensions = [];

    private const REBUILD_LOCK_SECONDS = 3600;

    /** @var array<string, ActivityDefinition> */
    private array $activities = [];

    private readonly NodeCatalog $nodeCatalog;

    public function __construct(private readonly Container $container)
    {
        $this->nodeCatalog = new NodeCatalog;
    }

    /**
     * How a node's id is shown, and which of its columns search can match.
     *
     * @param  class-string<Model>  $model
     */
    public function nodes(string $model): NodeBuilder
    {
        return new NodeBuilder($this->nodeCatalog, $model);
    }

    public function nodeCatalog(): NodeCatalog
    {
        return $this->nodeCatalog;
    }

    /**
     * Register an activity stream (e.g. reward redemptions) for yearly insights.
     */
    public function activity(string $name): ActivityBuilder
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Activity name must not be empty.');
        }

        return new ActivityBuilder($this, $this->activities[$name] ?? new ActivityDefinition(name: $name));
    }

    public function registerActivity(ActivityDefinition $definition): void
    {
        $this->activities[$definition->name] = $definition;
    }

    /**
     * @return list<ActivityDefinition>
     */
    public function activities(): array
    {
        return array_values($this->activities);
    }

    /**
     * A one-node summary of its nearest relationships and activity.
     */
    public function quickLook(string $graph, string $node, int $limit = QuickLookService::DEFAULT_LIMIT): ?QuickLook
    {
        return $this->container->make(QuickLookService::class)->look($graph, $node, $limit);
    }

    public function tree(string $name): TreeGraphBuilder
    {
        return new TreeGraphBuilder($this, $this->create($name, GraphKind::Tree));
    }

    public function directed(string $name): DirectedGraphBuilder
    {
        return new DirectedGraphBuilder($this, $this->create($name, GraphKind::Directed));
    }

    public function shared(string $name): SharedGraphBuilder
    {
        return new SharedGraphBuilder($this, $this->create($name, GraphKind::Shared));
    }

    /**
     * Register a graph kind supplied by the application.
     */
    public function define(string $kind, string $name): CustomGraphBuilder
    {
        if (trim($kind) === '') {
            throw new InvalidArgumentException('Graph kind must not be empty.');
        }

        return new CustomGraphBuilder($this, $this->create($name, $kind));
    }

    /**
     * Bind a source factory for a custom (or built-in) kind.
     *
     * @param  Closure(GraphDefinition): GraphSource  $factory
     */
    public function extend(string $kind, Closure $factory): void
    {
        $this->extensions[$kind] = $factory;
    }

    /**
     * Bind a source for one named graph. This wins over the kind extension.
     */
    public function registerSource(string $graph, GraphSource $source): void
    {
        $this->get($graph);

        $this->sources[$graph] = $source;
    }

    public function register(GraphDefinition $definition): void
    {
        $this->graphs[$definition->name] = $definition;
    }

    public function has(string $name): bool
    {
        return isset($this->graphs[$name]);
    }

    public function get(string $name): GraphDefinition
    {
        if (! isset($this->graphs[$name])) {
            throw new InvalidArgumentException("Graph [{$name}] is not registered.");
        }

        return $this->graphs[$name];
    }

    /**
     * @return list<GraphDefinition>
     */
    public function all(): array
    {
        return array_values($this->graphs);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->graphs);
    }

    /**
     * The payload cache bound for this application.
     */
    public function cache(): GraphCache
    {
        return $this->container->make(GraphCache::class);
    }

    public function source(string $graph): GraphSource
    {
        if (isset($this->sources[$graph])) {
            return $this->sources[$graph];
        }

        $definition = $this->get($graph);
        $kind = $definition->kindName();
        $factory = $this->extensions[$kind] ?? null;

        if ($factory instanceof Closure) {
            $source = $factory($definition);
            $this->sources[$graph] = $source;

            return $source;
        }

        if ($definition->stringOption('source_mode') === 'direct') {
            $source = $this->directSource($definition);

            if ($source instanceof GraphSource) {
                $this->sources[$graph] = $source;

                return $source;
            }
        }

        if ($definition->kindName() === GraphKind::Tree->value
            && $definition->model !== null
            && $definition->parentKey !== null) {
            $source = $this->container->make(ModelTreeGraphSource::class, ['graph' => $definition]);
            $this->sources[$graph] = $source;

            return $source;
        }

        if ($definition->kindName() === GraphKind::Directed->value
            && $definition->pivotTable !== null
            && $definition->pivotFrom !== null
            && $definition->pivotTo !== null) {
            $source = $this->container->make(DirectedGraphSource::class, ['graph' => $definition]);
            $this->sources[$graph] = $source;

            return $source;
        }

        if ($definition->kindName() === GraphKind::Shared->value
            && $definition->pivotTable !== null
            && $definition->nodeKey !== null
            && $definition->viaKey !== null) {
            $source = $this->container->make(PivotSharedGraphSource::class, ['graph' => $definition]);
            $this->sources[$graph] = $source;

            return $source;
        }

        if ($definition->stringOption('read_model') !== null) {
            return $this->container->make(ReadModelGraphSource::class);
        }

        return new NullGraphSource($this->revisions());
    }

    /**
     * The bundled live source for a graph registered with `->direct()`.
     */
    private function directSource(GraphDefinition $definition): ?GraphSource
    {
        return match ($definition->kindName()) {
            GraphKind::Tree->value => $definition->model !== null && $definition->parentKey !== null
                ? $this->container->make(DirectTreeGraphSource::class, ['graph' => $definition])
                : null,
            GraphKind::Directed->value => $definition->pivotTable !== null
                && $definition->pivotFrom !== null
                && $definition->pivotTo !== null
                ? $this->container->make(DirectDirectedGraphSource::class, ['graph' => $definition])
                : null,
            GraphKind::Shared->value => $definition->pivotTable !== null
                && $definition->nodeKey !== null
                && $definition->viaKey !== null
                ? $this->container->make(DirectSharedGraphSource::class, ['graph' => $definition])
                : null,
            default => null,
        };
    }

    /**
     * Cheap dataset marker for one graph.
     */
    public function revision(string $graph): string
    {
        return $this->source($graph)->revision($this->get($graph));
    }

    /**
     * Combined marker used by endpoints that read more than one graph.
     */
    public function revisionFor(string ...$graphs): string
    {
        $parts = [];

        foreach ($graphs as $graph) {
            $parts[] = $graph.':'.$this->revision($graph);
        }

        return md5(implode('|', $parts));
    }

    /**
     * The referral source used by the explorer.
     *
     * When the configured referral graph resolves to a source that implements
     * `ReferralGraphSource` (a model-bound tree graph does), it is used.
     * Otherwise the bundled read-model binding answers, which keeps the
     * imported explorer working unchanged.
     */
    public function referralSource(): ReferralGraphSource
    {
        $name = $this->container->make(NetworkExplorerConfig::class)->referralGraph();

        if ($this->has($name)) {
            $source = $this->source($name);

            if ($source instanceof ReferralGraphSource) {
                return $source;
            }
        }

        return $this->container->make(ReferralGraphSource::class);
    }

    /**
     * The directed source used by the following explorer.
     *
     * When the configured follow graph resolves to a source that implements
     * `FollowGraphSource` it is used; otherwise the null source answers with
     * an empty dataset.
     */
    public function followSource(?string $name = null): FollowGraphSource
    {
        $name ??= $this->container->make(NetworkExplorerConfig::class)->followGraph();

        if ($this->has($name)) {
            $source = $this->source($name);

            if ($source instanceof FollowGraphSource) {
                return $source;
            }
        }

        return $this->container->make(FollowGraphSource::class);
    }

    /**
     * The shared source used by the co-play / shared explorer.
     *
     * Any registered graph whose source implements `SharedGraphSource` can be
     * served — a model-bound entity map or a pivot-backed co-play graph — so
     * there is one explorer code path for "linked by what they share".
     */
    public function sharedSource(?string $name = null): SharedGraphSource
    {
        $name ??= $this->container->make(NetworkExplorerConfig::class)->sharedGraph();

        if ($this->has($name)) {
            $source = $this->source($name);

            if ($source instanceof SharedGraphSource) {
                return $source;
            }
        }

        return $this->container->make(NullSharedGraphSource::class);
    }

    /**
     * Rebuild one graph, invalidate its cache and announce the result.
     */
    public function rebuild(string $graph, bool $full = false): GraphRebuildResult
    {
        $definition = $this->get($graph);
        $store = $this->container->make(CacheRepository::class)->getStore();

        if (! $store instanceof LockProvider) {
            return $this->performRebuild($definition, $graph, $full);
        }

        // One rebuild per graph at a time: a second caller waits for the first
        // instead of interleaving writes into the same read-model rows.
        $lock = $store->lock('network-explorer:rebuild:'.$graph, self::REBUILD_LOCK_SECONDS);
        $lock->block(self::REBUILD_LOCK_SECONDS);

        try {
            return $this->performRebuild($definition, $graph, $full);
        } finally {
            $lock->release();
        }
    }

    private function performRebuild(GraphDefinition $definition, string $graph, bool $full): GraphRebuildResult
    {
        $started = hrtime(true);
        $result = $this->source($graph)->rebuild($definition, $full);

        $this->revisions()->bump($graph);
        $this->revisions()->bump();
        $this->cache()->forgetGraph($graph);

        $result = $result->with(
            revision: $this->revision($graph),
            durationMs: (hrtime(true) - $started) / 1_000_000,
        );

        $this->events()->dispatch(new GraphRebuilt(
            graph: $graph,
            kind: $definition->kindName(),
            revision: $result->revision,
            nodes: $result->nodes,
            edges: $result->edges,
            durationMs: $result->durationMs,
        ));

        return $result;
    }

    private function revisions(): GraphRevision
    {
        return $this->container->make(GraphRevision::class);
    }

    private function events(): Dispatcher
    {
        return $this->container->make(Dispatcher::class);
    }

    private function create(string $name, GraphKind|string $kind): GraphDefinition
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Graph name must not be empty.');
        }

        $definition = new GraphDefinition(name: $name, kind: $kind);
        $this->register($definition);

        return $definition;
    }
}
