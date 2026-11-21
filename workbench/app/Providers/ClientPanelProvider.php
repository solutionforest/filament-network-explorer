<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Filament\Panel;
use Filament\PanelProvider;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use Workbench\App\Http\Middleware\AutoLoginDemoUser;

final class ClientPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('client')
            ->path('client')
            ->login()
            ->middleware([AutoLoginDemoUser::class])
            ->brandName('Network Explorer — Client')
            ->plugin(
                NetworkExplorerPlugin::make()
                    ->graphs(['referrals', 'shared-attributes', 'follows', 'co-play'])
                    ->clientView()
                    ->navigationGroup('Reports')
                    ->navigationSort(10),
            );
    }
}
