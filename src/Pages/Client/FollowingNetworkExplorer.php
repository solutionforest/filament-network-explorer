<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Client;

use SolutionForest\FilamentNetworkExplorer\Pages\FollowingNetworkExplorer as BasePage;

class FollowingNetworkExplorer extends BasePage
{
    protected static function expectsClientView(): ?bool
    {
        return true;
    }
}
