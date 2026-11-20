<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Concerns;

use BackedEnum;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

trait HasNetworkExplorerNavigation
{
    use InteractsWithNetworkExplorerPlugin;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return static::networkExplorerPlugin()?->getNavigationGroup() ?? parent::getNavigationGroup();
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return static::networkExplorerPlugin()?->getNavigationIcon() ?? parent::getNavigationIcon();
    }

    public static function getNavigationSort(): ?int
    {
        return static::networkExplorerPlugin()?->getNavigationSort() ?? parent::getNavigationSort();
    }
}
