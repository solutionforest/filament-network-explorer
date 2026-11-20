<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages;

use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\AuthorizesNetworkExplorerAccess;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\HasNetworkExplorerNavigation;

class DeviceRelationshipMap extends Page
{
    use AuthorizesNetworkExplorerAccess;
    use HasNetworkExplorerNavigation;

    protected static ?string $navigationLabel = 'Device relationship map';

    protected static ?string $title = 'Device · Account relationship map';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static ?int $navigationSort = 10;

    protected string $view = 'network-explorer::pages.device-relationship-map';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected static function expectsClientView(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'mode' => 'admin',
            'redactIdentifiers' => false,
        ];
    }
}
