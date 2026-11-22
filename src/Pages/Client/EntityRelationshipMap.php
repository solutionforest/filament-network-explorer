<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages\Client;

use SolutionForest\FilamentNetworkExplorer\Pages\EntityRelationshipMap as BasePage;

class EntityRelationshipMap extends BasePage
{
    protected static function expectsClientView(): ?bool
    {
        return true;
    }
}
