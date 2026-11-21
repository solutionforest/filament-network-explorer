<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Concerns;

use Illuminate\Support\Facades\Gate;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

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

        $ability = app(NetworkExplorerConfig::class)->authorizationAbility();

        return $ability === null || Gate::allows($ability);
    }
}
