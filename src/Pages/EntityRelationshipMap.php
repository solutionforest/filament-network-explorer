<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Pages;

use SolutionForest\FilamentNetworkExplorer\Explorers\EntityMapExplorer;

class EntityRelationshipMap extends ExplorerPage
{
    public static function getExplorerId(): string
    {
        return EntityMapExplorer::ID;
    }

    protected static function expectsClientView(): ?bool
    {
        return false;
    }
}
