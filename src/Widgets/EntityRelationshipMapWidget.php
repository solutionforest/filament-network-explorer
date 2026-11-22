<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Widgets;

use SolutionForest\FilamentNetworkExplorer\Explorers\EntityMapExplorer;

class EntityRelationshipMapWidget extends ExplorerWidget
{
    public static function getExplorerId(): string
    {
        return EntityMapExplorer::ID;
    }
}
