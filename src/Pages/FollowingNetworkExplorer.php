<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages;

use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Widgets\Widget;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\AcceptsFocus;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\AuthorizesNetworkExplorerAccess;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\HasNetworkExplorerNavigation;
use SolutionForest\FilamentNetworkExplorer\Widgets\FollowingNetworkExplorerWidget;

class FollowingNetworkExplorer extends Page
{
    use AcceptsFocus;
    use AuthorizesNetworkExplorerAccess;
    use HasNetworkExplorerNavigation;

    protected static ?string $navigationLabel = 'Following network explorer';

    protected static ?string $title = 'Following network explorer';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 30;

    protected string $view = 'network-explorer::pages.following-network-explorer';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected static function expectsClientView(): bool
    {
        return false;
    }

    /**
     * @return class-string<Widget>
     */
    public function getGraphWidget(): string
    {
        return FollowingNetworkExplorerWidget::class;
    }
}
