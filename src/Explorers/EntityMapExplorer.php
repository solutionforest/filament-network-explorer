<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Explorers;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\EntityRelationshipMap as ClientEntityRelationshipMap;
use SolutionForest\FilamentNetworkExplorer\Pages\EntityRelationshipMap;
use SolutionForest\FilamentNetworkExplorer\Widgets\EntityRelationshipMapWidget;

/**
 * Items linked by the details they share.
 */
class EntityMapExplorer extends Explorer
{
    public const ID = 'entity-map';

    public const GRAPH = 'shared-attributes';

    public function getId(): string
    {
        return self::ID;
    }

    public function getGraph(): string
    {
        return self::GRAPH;
    }

    public function getPage(bool $clientView): string
    {
        return $clientView ? ClientEntityRelationshipMap::class : EntityRelationshipMap::class;
    }

    public function getWidget(): string
    {
        return EntityRelationshipMapWidget::class;
    }

    public function isEnabledByDefault(): bool
    {
        return $this->config->entityMapEnabled();
    }

    public function getDefaultNavigationSort(): int
    {
        return 10;
    }

    protected function getDefaultNavigationIcon(): BackedEnum
    {
        return Heroicon::OutlinedCube;
    }
}
