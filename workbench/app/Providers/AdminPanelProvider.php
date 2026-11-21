<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Filament\Panel;
use Filament\PanelProvider;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use Workbench\App\Filament\Resources\FollowPeople\FollowPersonResource;
use Workbench\App\Http\Middleware\AutoLoginDemoUser;

final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('admin')
            ->path('admin')
            ->default()
            ->login()
            ->middleware([AutoLoginDemoUser::class])
            ->brandName('Network Explorer Demo')
            ->resources([
                FollowPersonResource::class,
            ])
            ->plugin(
                NetworkExplorerPlugin::make()
                    ->graphs(['referrals', 'shared-attributes', 'follows', 'co-play'])
                    ->navigationGroup('Fraud')
                    ->navigationSort(10),
            );
    }
}
