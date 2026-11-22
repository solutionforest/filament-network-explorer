<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages;

use SolutionForest\FilamentNetworkExplorer\Explorers\FollowExplorer;

class FollowingNetworkExplorer extends ExplorerPage
{
    public static function getExplorerId(): string
    {
        return FollowExplorer::ID;
    }

    protected static function expectsClientView(): ?bool
    {
        return false;
    }
}
