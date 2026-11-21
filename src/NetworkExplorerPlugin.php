<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer;

use BackedEnum;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Route;
use SolutionForest\FilamentNetworkExplorer\Http\Controllers\GraphController;
use SolutionForest\FilamentNetworkExplorer\Pages\ActivityInsights;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\EntityRelationshipMap as ClientEntityRelationshipMap;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\FollowingNetworkExplorer as ClientFollowingNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\ReferralNetworkExplorer as ClientReferralNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\SharedNetworkExplorer as ClientSharedNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\EntityRelationshipMap;
use SolutionForest\FilamentNetworkExplorer\Pages\FollowingNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\NetworkQuickLook;
use SolutionForest\FilamentNetworkExplorer\Pages\ReferralNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\SharedNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use UnitEnum;

/**
 * Filament panel plugin.
 *
 * Instances are created per panel, so every configuration value is instance
 * state. Nothing is stored statically, which keeps panel registration and page
 * rendering safe under Laravel Octane.
 */
final class NetworkExplorerPlugin implements Plugin
{
    public const ID = 'filament-network-explorer';

    private ?bool $clientView = null;

    private ?bool $entityMap = null;

    private ?bool $referralExplorer = null;

    private ?bool $followExplorer = null;

    private ?bool $sharedExplorer = null;

    private bool $quickLookPage = true;

    private bool $activityInsights = true;

    private string|UnitEnum|null $navigationGroup = null;

    private string|BackedEnum|Htmlable|null $navigationIcon = null;

    private ?int $navigationSort = null;

    private ?int $cacheTtl = null;

    private ?int $sharedAttributeThreshold = null;

    private ?int $maxNodesPerView = null;

    /** @var list<string>|null */
    private ?array $graphs = null;

    public function __construct(private readonly NetworkExplorerConfig $config) {}

    public static function make(?NetworkExplorerConfig $config = null): static
    {
        if (! $config instanceof NetworkExplorerConfig) {
            /** @var NetworkExplorerConfig $resolved */
            $resolved = app(NetworkExplorerConfig::class);
            $config = $resolved;
        }

        return new self($config);
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function register(Panel $panel): void
    {
        $pages = [];

        if ($this->hasEntityMap()) {
            $pages[] = $this->isClientView()
                ? ClientEntityRelationshipMap::class
                : EntityRelationshipMap::class;
        }

        if ($this->hasReferralExplorer()) {
            $pages[] = $this->isClientView()
                ? ClientReferralNetworkExplorer::class
                : ReferralNetworkExplorer::class;
        }

        if ($this->hasFollowExplorer()) {
            $pages[] = $this->isClientView()
                ? ClientFollowingNetworkExplorer::class
                : FollowingNetworkExplorer::class;
        }

        if ($this->hasSharedExplorer()) {
            $pages[] = $this->isClientView()
                ? ClientSharedNetworkExplorer::class
                : SharedNetworkExplorer::class;
        }

        if ($this->quickLookPage && ($this->hasReferralExplorer() || $this->hasFollowExplorer() || $this->hasSharedExplorer())) {
            $pages[] = NetworkQuickLook::class;
        }

        if ($this->activityInsights) {
            $pages[] = ActivityInsights::class;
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
                });
        });
    }

    public function boot(Panel $panel): void
    {
        // Intentionally empty: all registration happens in register().
    }

    /**
     * The quick look page: pick a node and see its nearest relationships.
     */
    public function quickLookPage(bool $enabled = true): static
    {
        $this->quickLookPage = $enabled;

        return $this;
    }

    public function hasQuickLookPage(): bool
    {
        return $this->quickLookPage;
    }

    /**
     * The activity insights page. It only shows when an activity is registered.
     */
    public function activityInsights(bool $enabled = true): static
    {
        $this->activityInsights = $enabled;

        return $this;
    }

    public function hasActivityInsights(): bool
    {
        return $this->activityInsights;
    }

    public function clientView(bool $enabled = true): static
    {
        $this->clientView = $enabled;

        return $this;
    }

    public function entityMap(bool $enabled = true): static
    {
        $this->entityMap = $enabled;

        return $this;
    }

    public function referralExplorer(bool $enabled = true): static
    {
        $this->referralExplorer = $enabled;

        return $this;
    }

    public function followExplorer(bool $enabled = true): static
    {
        $this->followExplorer = $enabled;

        return $this;
    }

    public function sharedExplorer(bool $enabled = true): static
    {
        $this->sharedExplorer = $enabled;

        return $this;
    }

    public function navigationGroup(string|UnitEnum|null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function navigationIcon(string|BackedEnum|Htmlable|null $icon): static
    {
        $this->navigationIcon = $icon;

        return $this;
    }

    public function navigationSort(?int $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function cacheTtl(int $seconds): static
    {
        $this->cacheTtl = $seconds;

        return $this;
    }

    public function sharedAttributeThreshold(int $threshold): static
    {
        $this->sharedAttributeThreshold = $threshold;

        return $this;
    }

    public function maxNodesPerView(int $maxNodes): static
    {
        $this->maxNodesPerView = $maxNodes;

        return $this;
    }

    /**
     * Restrict this panel to the named graphs.
     *
     * The bundled names are `referrals` (tree) and `shared-attributes`
     * (shared). Other names are accepted for forward compatibility; the
     * bundled pages ignore them until a custom page is registered.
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
        if ($this->entityMap !== null) {
            return $this->entityMap;
        }

        if ($this->graphs !== null) {
            return in_array('shared-attributes', $this->graphs, true);
        }

        return $this->config->entityMapEnabled();
    }

    public function hasReferralExplorer(): bool
    {
        if ($this->referralExplorer !== null) {
            return $this->referralExplorer;
        }

        if ($this->graphs !== null) {
            return in_array('referrals', $this->graphs, true);
        }

        return $this->config->referralExplorerEnabled();
    }

    public function hasFollowExplorer(): bool
    {
        if ($this->followExplorer !== null) {
            return $this->followExplorer;
        }

        if ($this->graphs !== null) {
            return in_array($this->config->followGraph(), $this->graphs, true);
        }

        return $this->config->followExplorerEnabled();
    }

    public function hasSharedExplorer(): bool
    {
        if ($this->sharedExplorer !== null) {
            return $this->sharedExplorer;
        }

        if ($this->graphs !== null) {
            return in_array($this->config->sharedGraph(), $this->graphs, true);
        }

        return $this->config->sharedExplorerEnabled();
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        return $this->navigationGroup;
    }

    public function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return $this->navigationIcon;
    }

    public function getNavigationSort(): ?int
    {
        return $this->navigationSort;
    }

    public function getCacheTtl(): int
    {
        return $this->cacheTtl ?? $this->config->cacheTtl();
    }

    public function getSharedAttributeThreshold(): int
    {
        return $this->sharedAttributeThreshold ?? $this->config->sharedAttributeThreshold();
    }

    public function getMaxNodesPerView(): int
    {
        return $this->maxNodesPerView ?? $this->config->maxNodesPerView();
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
}
