<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\HasNetworkExplorerNavigation;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * One quick look widget per enabled explorer graph, in admin and client panels.
 */
class NetworkQuickLook extends Page
{
    use HasNetworkExplorerNavigation;

    protected static ?string $navigationLabel = 'Quick look';

    protected static ?string $title = 'Quick look';

    protected static ?string $slug = 'network-quick-look';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    protected static ?int $navigationSort = 50;

    protected string $view = 'network-explorer::pages.network-quick-look';

    public static function canAccess(): bool
    {
        $plugin = static::networkExplorerPlugin();

        if (! $plugin instanceof NetworkExplorerPlugin || ! $plugin->hasQuickLookPage() || static::graphsFor($plugin) === []) {
            return false;
        }

        $ability = app(NetworkExplorerConfig::class)->authorizationAbility();

        return $ability === null || Gate::allows($ability);
    }

    /**
     * @return list<string>
     */
    public function getGraphs(): array
    {
        $plugin = static::networkExplorerPlugin();

        return $plugin instanceof NetworkExplorerPlugin ? static::graphsFor($plugin) : [];
    }

    /**
     * @return list<string>
     */
    protected static function graphsFor(NetworkExplorerPlugin $plugin): array
    {
        $config = app(NetworkExplorerConfig::class);
        $graphs = [];

        foreach ([
            [$plugin->hasReferralExplorer(), $config->referralGraph()],
            [$plugin->hasFollowExplorer(), $config->followGraph()],
            [$plugin->hasSharedExplorer(), $config->sharedGraph()],
        ] as [$enabled, $graph]) {
            if ($enabled && NetworkGraph::has($graph) && NetworkGraph::get($graph)->kindName() !== 'custom') {
                $graphs[] = $graph;
            }
        }

        return array_values(array_unique($graphs));
    }
}
