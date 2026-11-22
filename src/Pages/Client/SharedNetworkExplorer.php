<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Client;

use SolutionForest\FilamentNetworkExplorer\Pages\SharedNetworkExplorer as BasePage;

class SharedNetworkExplorer extends BasePage
{
    protected static function expectsClientView(): ?bool
    {
        return true;
    }
}
