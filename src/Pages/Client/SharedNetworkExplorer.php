<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Client;

use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Widgets\Widget;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\AcceptsFocus;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\AuthorizesNetworkExplorerAccess;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\HasNetworkExplorerNavigation;
use SolutionForest\FilamentNetworkExplorer\Widgets\SharedNetworkExplorerWidget;

class SharedNetworkExplorer extends Page
{
    use AcceptsFocus;
    use AuthorizesNetworkExplorerAccess;
    use HasNetworkExplorerNavigation;

    protected static ?string $navigationLabel = 'Co-play report';

    protected static ?string $title = 'Co-play report';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-puzzle-piece';

    protected static ?int $navigationSort = 40;

    protected string $view = 'network-explorer::pages.shared-network-explorer';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected static function expectsClientView(): bool
    {
        return true;
    }

    /**
     * @return class-string<Widget>
     */
    public function getGraphWidget(): string
    {
        return SharedNetworkExplorerWidget::class;
    }
}
