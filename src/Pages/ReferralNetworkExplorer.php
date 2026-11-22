<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages;

use SolutionForest\FilamentNetworkExplorer\Explorers\ReferralExplorer;

class ReferralNetworkExplorer extends ExplorerPage
{
    public static function getExplorerId(): string
    {
        return ReferralExplorer::ID;
    }

    protected static function expectsClientView(): ?bool
    {
        return false;
    }
}
