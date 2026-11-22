<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Explorers;

use BackedEnum;
use Filament\Support\Icons\Heroicon;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\ReferralNetworkExplorer as ClientReferralNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\ReferralNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Widgets\ReferralNetworkExplorerWidget;

/**
 * Who invited whom.
 */
class ReferralExplorer extends Explorer
{
    public const ID = 'referral-explorer';

    public function getId(): string
    {
        return self::ID;
    }

    public function getGraph(): string
    {
        return $this->config->referralGraph();
    }

    public function getKind(): string
    {
        return GraphKind::Tree->value;
    }

    public function getGraphAliases(): array
    {
        // `referrals` keeps working when `referral_graph` points elsewhere.
        return [$this->getGraph(), 'referrals'];
    }

    public function getPage(bool $clientView): string
    {
        return $clientView ? ClientReferralNetworkExplorer::class : ReferralNetworkExplorer::class;
    }

    public function getWidget(): string
    {
        return ReferralNetworkExplorerWidget::class;
    }

    public function isEnabledByDefault(): bool
    {
        return $this->config->referralExplorerEnabled();
    }

    public function getDefaultNavigationSort(): int
    {
        return 20;
    }

    protected function getDefaultNavigationIcon(): BackedEnum
    {
        return Heroicon::OutlinedShare;
    }
}
