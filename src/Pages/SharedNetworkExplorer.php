<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages;

use SolutionForest\FilamentNetworkExplorer\Explorers\SharedExplorer;

class SharedNetworkExplorer extends ExplorerPage
{
    public static function getExplorerId(): string
    {
        return SharedExplorer::ID;
    }

    protected static function expectsClientView(): ?bool
    {
        return false;
    }
}
