<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\HasNetworkExplorerNavigation;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;
use SolutionForest\FilamentNetworkExplorer\Support\Text;

/**
 * One quick look widget per enabled explorer graph, in admin and client panels.
 */
class NetworkQuickLook extends Page
{
    use HasNetworkExplorerNavigation;

    protected static ?string $slug = 'network-quick-look';

    protected string $view = 'network-explorer::pages.network-quick-look';

    public static function canAccess(): bool
    {
        $plugin = NetworkExplorerPlugin::current();

        return $plugin instanceof NetworkExplorerPlugin
            && $plugin->hasQuickLookPage()
            && static::graphsFor($plugin) !== []
            && app(Authorization::class)->allows();
    }

    public static function getNavigationLabel(): string
    {
        return Text::get('quick_look.label');
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return NetworkExplorerPlugin::current()?->getNavigationIcon() ?? Heroicon::OutlinedEye;
    }

    public static function getNavigationSort(): int
    {
        return NetworkExplorerPlugin::current()?->getNavigationSort() ?? 50;
    }

    public function getTitle(): string
    {
        return Text::get('quick_look.label');
    }

    /**
     * @return list<string>
     */
    public function getGraphs(): array
    {
        $plugin = NetworkExplorerPlugin::current();

        return $plugin instanceof NetworkExplorerPlugin ? static::graphsFor($plugin) : [];
    }

    /**
     * @return list<string>
     */
    protected static function graphsFor(NetworkExplorerPlugin $plugin): array
    {
        $graphs = [];

        foreach ($plugin->getEnabledExplorers() as $explorer) {
            if ($explorer->getKind() !== null && NetworkGraph::has($explorer->getGraph())) {
                $graphs[] = $explorer->getGraph();
            }
        }

        return array_values(array_unique($graphs));
    }
}
