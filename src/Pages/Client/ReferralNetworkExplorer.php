<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Client;

use SolutionForest\FilamentNetworkExplorer\Pages\ReferralNetworkExplorer as BasePage;

class ReferralNetworkExplorer extends BasePage
{
    protected static function expectsClientView(): ?bool
    {
        return true;
    }
}
