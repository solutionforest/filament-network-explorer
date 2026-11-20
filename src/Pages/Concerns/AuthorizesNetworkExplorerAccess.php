<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Concerns;

use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;

trait AuthorizesNetworkExplorerAccess
{
    use InteractsWithNetworkExplorerPlugin;

    abstract protected static function expectsClientView(): bool;

    public static function canAccess(): bool
    {
        $plugin = static::networkExplorerPlugin();

        if (! $plugin instanceof NetworkExplorerPlugin) {
            return false;
        }

        return $plugin->isClientView() === static::expectsClientView();
    }
}
