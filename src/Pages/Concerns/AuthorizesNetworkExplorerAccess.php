<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Concerns;

use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;

trait AuthorizesNetworkExplorerAccess
{
    use InteractsWithNetworkExplorerPlugin;

    abstract protected static function expectsClientView(): bool;

    public static function canAccess(): bool
    {
        $plugin = static::networkExplorerPlugin();

        if (! $plugin instanceof NetworkExplorerPlugin || $plugin->isClientView() !== static::expectsClientView()) {
            return false;
        }

        return app(Authorization::class)->allows();
    }
}
