<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\Explorers;

use SolutionForest\FilamentNetworkExplorer\Explorers\Explorer;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;

final class PaymentExplorer extends Explorer
{
    public function getId(): string
    {
        return 'payment-explorer';
    }

    public function getGraph(): string
    {
        return 'payments';
    }

    public function getKind(): string
    {
        return GraphKind::Directed->value;
    }

    public function getPage(bool $clientView): string
    {
        return PaymentExplorerPage::class;
    }

    public function getWidget(): string
    {
        return PaymentExplorerWidget::class;
    }
}
