<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Widgets;

use SolutionForest\FilamentNetworkExplorer\Explorers\FollowExplorer;

class FollowingNetworkExplorerWidget extends ExplorerWidget
{
    public static function getExplorerId(): string
    {
        return FollowExplorer::ID;
    }
}
