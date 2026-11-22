<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Widgets;

use SolutionForest\FilamentNetworkExplorer\Explorers\ReferralExplorer;

class ReferralNetworkExplorerWidget extends ExplorerWidget
{
    public static function getExplorerId(): string
    {
        return ReferralExplorer::ID;
    }
}
