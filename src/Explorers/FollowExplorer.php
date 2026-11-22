<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Explorers;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\FollowingNetworkExplorer as ClientFollowingNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\FollowingNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Widgets\FollowingNetworkExplorerWidget;

/**
 * Who follows whom.
 */
class FollowExplorer extends Explorer
{
    public const ID = 'follow-explorer';

    public function getId(): string
    {
        return self::ID;
    }

    public function getGraph(): string
    {
        return $this->config->followGraph();
    }

    public function getKind(): string
    {
        return GraphKind::Directed->value;
    }

    public function getPage(bool $clientView): string
    {
        return $clientView ? ClientFollowingNetworkExplorer::class : FollowingNetworkExplorer::class;
    }

    public function getWidget(): string
    {
        return FollowingNetworkExplorerWidget::class;
    }

    public function isEnabledByDefault(): bool
    {
        return $this->config->followExplorerEnabled();
    }

    public function getDefaultNavigationSort(): int
    {
        return 30;
    }

    protected function getDefaultNavigationIcon(): BackedEnum
    {
        return Heroicon::OutlinedUserGroup;
    }
}
