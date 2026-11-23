<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer;

use BackedEnum;
use Closure;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Components\Component;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use SolutionForest\FilamentNetworkExplorer\Explorers\EntityMapExplorer;
use SolutionForest\FilamentNetworkExplorer\Explorers\Explorer;
use SolutionForest\FilamentNetworkExplorer\Explorers\FollowExplorer;
use SolutionForest\FilamentNetworkExplorer\Explorers\ReferralExplorer;
use SolutionForest\FilamentNetworkExplorer\Explorers\SharedExplorer;
use SolutionForest\FilamentNetworkExplorer\Http\Controllers\GraphController;
use SolutionForest\FilamentNetworkExplorer\Http\Controllers\RelatedGraphController;
use SolutionForest\FilamentNetworkExplorer\Pages\NetworkQuickLook;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use UnitEnum;

/**
 * Filament panel plugin.
 *
 * Instances are created per panel, so every configuration value is instance
 * state. Nothing is stored statically, which keeps panel registration and page
 * rendering safe under Laravel Octane.
 */
class NetworkExplorerPlugin extends Component implements Plugin
{
    public const ID = 'filament-network-explorer';

    protected string $evaluationIdentifier = 'plugin';

    protected ?bool $clientView = null;

    protected bool|Closure $hasQuickLookPage = true;

    protected string|UnitEnum|Closure|null $navigationGroup = null;

    protected string|BackedEnum|Htmlable|Closure|null $navigationIcon = null;

    protected int|Closure|null $navigationSort = null;

    protected int|Closure|null $cacheTtl = null;

    protected int|Closure|null $sharedAttributeThreshold = null;

    protected int|Closure|null $maxNodesPerView = null;

    /** @var list<string>|null */
    protected ?array $graphs = null;

    /** @var array<string, Explorer> */
    protected array $explorers = [];

    /** @var array<string, bool|Closure> */
    protected array $explorerVisibility = [];

    protected bool|Closure $isSharedAcrossTenants = false;

    protected ?Panel $panel = null;

    final public function __construct(protected readonly NetworkExplorerConfig $config)
    {
        $this->explorers([
            EntityMapExplorer::class,
            ReferralExplorer::class,
            FollowExplorer::class,
            SharedExplorer::class,
        ]);
    }

    public static function make(): static
    {
        return (new static(app(NetworkExplorerConfig::class)))->configure();
    }

    /**
     * The plugin of the current panel.
     */
    public static function get(): static
    {
        return static::current()
            ?? throw new InvalidArgumentException('The current panel does not use the network explorer plugin.');
    }

    /**
     * The plugin of the current panel, or null when that panel does not use it.
     */
    public static function current(): ?static
    {
        $panel = Filament::getCurrentPanel();

        if (! $panel instanceof Panel || ! $panel->hasPlugin(self::ID)) {
            return null;
        }

        $plugin = $panel->getPlugin(self::ID);

        return $plugin instanceof static ? $plugin : null;
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function register(Panel $panel): void
    {
        $this->panel = $panel;

        $pages = [];
        $hasQuickLook = false;

        foreach ($this->explorers as $explorer) {
            if ($this->shouldRegisterExplorer($explorer)) {
                $pages[] = $explorer->getPage($this->isClientView());
                $hasQuickLook = $hasQuickLook || $explorer->getKind() !== null;
            }
        }

        if ($hasQuickLook && ($this->hasQuickLookPage instanceof Closure || $this->hasQuickLookPage)) {
            $pages[] = NetworkQuickLook::class;
        }

        if ($pages !== []) {
            $panel->pages($pages);
        }

        // Tenant routes resolve the current tenant (and the `{tenant}` prefix) so
        // cache keys and graph scopes are tenant-aware; without tenancy they are
        // plain authenticated routes.
        $panel->authenticatedTenantRoutes(static function (Panel $panel): void {
            Route::prefix('network-explorer')
                ->middleware('auth:'.$panel->getAuthGuard())
                ->name('network-explorer.')
                ->group(static function (): void {
                    Route::get('overview', [GraphController::class, 'overview'])->name('overview');
                    Route::get('clusters/{cluster}', [GraphController::class, 'cluster'])->name('clusters.show');
                    Route::get('networks/{network}', [GraphController::class, 'network'])->name('networks.show');
                    Route::get('entities/{entity}/attributes', [GraphController::class, 'entityAttributes'])->name('entities.attributes');
                    Route::get('search', [GraphController::class, 'search'])->middleware('throttle:60,1')->name('search');
                    Route::get('follows/overview', [GraphController::class, 'followOverview'])->name('follows.overview');
                    Route::get('follows/people/{person}/ego', [GraphController::class, 'followEgo'])->name('follows.ego');
                    Route::get('shared/overview', [GraphController::class, 'sharedOverview'])->name('shared.overview');
                    Route::get('shared/groups/{group}', [GraphController::class, 'sharedGroup'])->name('shared.groups.show');
                    Route::get('related/{graph}/{node}', [RelatedGraphController::class, 'open'])->name('related');
                });
        });
    }

    public function boot(Panel $panel): void
    {
        // Intentionally empty: all registration happens in register().
    }

    /**
     * Add explorers, or replace a bundled one by registering the same id.
     *
     * @param  array<Explorer|class-string<Explorer>>  $explorers
     */
    public function explorers(array $explorers): static
    {
        foreach ($explorers as $explorer) {
            $explorer = is_string($explorer) ? $explorer::make() : $explorer;

            $this->explorers[$explorer->getId()] = $explorer;
        }

        return $this;
    }

    /**
     * @return array<string, Explorer>
     */
    public function getExplorers(): array
    {
        return $this->explorers;
    }

    public function getExplorer(string $id): ?Explorer
    {
        return $this->explorers[$id] ?? null;
    }

    /**
     * @return list<Explorer>
     */
    public function getEnabledExplorers(): array
    {
        return array_values(array_filter(
            $this->explorers,
            fn (Explorer $explorer): bool => $this->isExplorerEnabled($explorer->getId()),
        ));
    }

    public function isExplorerEnabled(string $id): bool
    {
        return ! $this->isBlockedByTenancy() && $this->isExplorerSwitchedOn($id);
    }

    /**
     * Allow a panel with tenancy to show the graphs.
     *
     * The bundled sources do not filter by tenant, so every tenant sees the
     * same data. Only call this when the data is meant to be shared, or when
     * your own sources filter by `GraphScope::$tenantId`.
     */
    public function sharedAcrossTenants(bool|Closure $condition = true): static
    {
        $this->isSharedAcrossTenants = $condition;

        return $this;
    }

    public function isSharedAcrossTenants(): bool
    {
        return (bool) $this->evaluate($this->isSharedAcrossTenants);
    }

    /**
     * A tenant panel shows nothing until it opts in, so one tenant can never
     * read another tenant's graph by default.
     */
    public function isBlockedByTenancy(): bool
    {
        $panel = $this->panel ?? Filament::getCurrentPanel();

        return $panel instanceof Panel && $panel->hasTenancy() && ! $this->isSharedAcrossTenants();
    }

    protected function isExplorerSwitchedOn(string $id): bool
    {
        $explorer = $this->getExplorer($id);

        if (! $explorer instanceof Explorer) {
            return false;
        }

        $visibility = $this->explorerVisibility[$id] ?? $explorer->getVisibility();

        if ($visibility !== null) {
            return (bool) $this->evaluate($visibility);
        }

        if ($this->graphs !== null) {
            return array_intersect($explorer->getGraphAliases(), $this->graphs) !== [];
        }

        return $explorer->isEnabledByDefault();
    }

    /**
     * Show the quick look page: pick a node and see its nearest relationships.
     */
    public function quickLookPage(bool|Closure $condition = true): static
    {
        $this->hasQuickLookPage = $condition;

        return $this;
    }

    public function hasQuickLookPage(): bool
    {
        return (bool) $this->evaluate($this->hasQuickLookPage);
    }

    /**
     * This picks the page classes when the panel is registered, so it cannot
     * be a Closure. Use a second panel for a second audience.
     */
    public function clientView(bool $condition = true): static
    {
        $this->clientView = $condition;

        return $this;
    }

    public function entityMap(bool|Closure $condition = true): static
    {
        return $this->explorerVisible(EntityMapExplorer::ID, $condition);
    }

    public function referralExplorer(bool|Closure $condition = true): static
    {
        return $this->explorerVisible(ReferralExplorer::ID, $condition);
    }

    public function followExplorer(bool|Closure $condition = true): static
    {
        return $this->explorerVisible(FollowExplorer::ID, $condition);
    }

    public function sharedExplorer(bool|Closure $condition = true): static
    {
        return $this->explorerVisible(SharedExplorer::ID, $condition);
    }

    /**
     * A Closure is evaluated per request, so it can look at the current user.
     */
    public function explorerVisible(string $id, bool|Closure $condition = true): static
    {
        $this->explorerVisibility[$id] = $condition;

        return $this;
    }

    public function navigationGroup(string|UnitEnum|Closure|null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function navigationIcon(string|BackedEnum|Htmlable|Closure|null $icon): static
    {
        $this->navigationIcon = $icon;

        return $this;
    }

    public function navigationSort(int|Closure|null $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function cacheTtl(int|Closure $seconds): static
    {
        $this->cacheTtl = $seconds;

        return $this;
    }

    public function sharedAttributeThreshold(int|Closure $threshold): static
    {
        $this->sharedAttributeThreshold = $threshold;

        return $this;
    }

    public function maxNodesPerView(int|Closure $maxNodes): static
    {
        $this->maxNodesPerView = $maxNodes;

        return $this;
    }

    /**
     * Show only the explorers that read these graphs.
     *
     * @param  list<string>  $graphs
     */
    public function graphs(array $graphs): static
    {
        $this->graphs = $graphs;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getGraphs(): array
    {
        return $this->graphs ?? $this->config->graphs();
    }

    public function isClientView(): bool
    {
        return $this->clientView ?? $this->config->clientView();
    }

    public function hasEntityMap(): bool
    {
        return $this->isExplorerEnabled(EntityMapExplorer::ID);
    }

    public function hasReferralExplorer(): bool
    {
        return $this->isExplorerEnabled(ReferralExplorer::ID);
    }

    public function hasFollowExplorer(): bool
    {
        return $this->isExplorerEnabled(FollowExplorer::ID);
    }

    public function hasSharedExplorer(): bool
    {
        return $this->isExplorerEnabled(SharedExplorer::ID);
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        $group = $this->evaluate($this->navigationGroup);

        return is_string($group) || $group instanceof UnitEnum ? $group : null;
    }

    public function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        $icon = $this->evaluate($this->navigationIcon);

        return is_string($icon) || $icon instanceof BackedEnum || $icon instanceof Htmlable ? $icon : null;
    }

    public function getNavigationSort(): ?int
    {
        return $this->evaluateInteger($this->navigationSort);
    }

    public function getCacheTtl(): int
    {
        return $this->evaluateInteger($this->cacheTtl) ?? $this->config->cacheTtl();
    }

    public function getSharedAttributeThreshold(): int
    {
        return $this->evaluateInteger($this->sharedAttributeThreshold) ?? $this->config->sharedAttributeThreshold();
    }

    public function getMaxNodesPerView(): int
    {
        return $this->evaluateInteger($this->maxNodesPerView) ?? $this->config->maxNodesPerView();
    }

    public function getCriticalSeverityThreshold(): int
    {
        return $this->config->criticalSeverityThreshold();
    }

    public function getWarningSeverityThreshold(): int
    {
        return $this->config->warningSeverityThreshold();
    }

    public function shouldRedactIdentifiers(): bool
    {
        return $this->isClientView() && $this->config->redactIdentifiers();
    }

    protected function evaluateInteger(int|Closure|null $value): ?int
    {
        $evaluated = $this->evaluate($value);

        return is_int($evaluated) ? $evaluated : null;
    }

    /**
     * A Closure cannot be evaluated while the panel registers, so its page is
     * always registered and `canAccess()` decides per request.
     */
    protected function shouldRegisterExplorer(Explorer $explorer): bool
    {
        $visibility = $this->explorerVisibility[$explorer->getId()] ?? $explorer->getVisibility();

        // Tenancy may be configured after the plugin, so it is checked per request.
        return $visibility instanceof Closure || $this->isExplorerSwitchedOn($explorer->getId());
    }
}
