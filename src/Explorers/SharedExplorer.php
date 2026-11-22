<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Explorers;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\SharedNetworkExplorer as ClientSharedNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\SharedNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Widgets\SharedNetworkExplorerWidget;

/**
 * Who takes part in the same things, for example co-play.
 */
class SharedExplorer extends Explorer
{
    public const ID = 'shared-explorer';

    public function getId(): string
    {
        return self::ID;
    }

    public function getGraph(): string
    {
        return $this->config->sharedGraph();
    }

    public function getKind(): string
    {
        return GraphKind::Shared->value;
    }

    public function getPage(bool $clientView): string
    {
        return $clientView ? ClientSharedNetworkExplorer::class : SharedNetworkExplorer::class;
    }

    public function getWidget(): string
    {
        return SharedNetworkExplorerWidget::class;
    }

    public function isEnabledByDefault(): bool
    {
        return $this->config->sharedExplorerEnabled();
    }

    public function getDefaultNavigationSort(): int
    {
        return 40;
    }

    protected function getDefaultNavigationIcon(): BackedEnum
    {
        return Heroicon::OutlinedPuzzlePiece;
    }
}
