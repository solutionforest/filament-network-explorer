<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Widgets;

use SolutionForest\FilamentNetworkExplorer\Explorers\SharedExplorer;

class SharedNetworkExplorerWidget extends ExplorerWidget
{
    public static function getExplorerId(): string
    {
        return SharedExplorer::ID;
    }
}
