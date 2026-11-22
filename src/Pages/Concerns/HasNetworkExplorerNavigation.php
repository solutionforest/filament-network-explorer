<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Concerns;

use BackedEnum;
use Illuminate\Contracts\Support\Htmlable;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use UnitEnum;

trait HasNetworkExplorerNavigation
{
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return NetworkExplorerPlugin::current()?->getNavigationGroup() ?? parent::getNavigationGroup();
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return NetworkExplorerPlugin::current()?->getNavigationIcon() ?? parent::getNavigationIcon();
    }

    public static function getNavigationSort(): ?int
    {
        return NetworkExplorerPlugin::current()?->getNavigationSort() ?? parent::getNavigationSort();
    }
}
