<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Concerns;

use Filament\Facades\Filament;
use Filament\Panel;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;

trait InteractsWithNetworkExplorerPlugin
{
    protected static function networkExplorerPlugin(): ?NetworkExplorerPlugin
    {
        $panel = Filament::getCurrentPanel();

        if (! $panel instanceof Panel) {
            return null;
        }

        if (! $panel->hasPlugin(NetworkExplorerPlugin::ID)) {
            return null;
        }

        $plugin = $panel->getPlugin(NetworkExplorerPlugin::ID);

        return $plugin instanceof NetworkExplorerPlugin ? $plugin : null;
    }
}
