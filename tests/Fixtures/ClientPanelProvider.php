<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;

final class ClientPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('client')
            ->path('client')
            ->plugin(
                NetworkExplorerPlugin::make()->clientView(),
            );
    }
}
