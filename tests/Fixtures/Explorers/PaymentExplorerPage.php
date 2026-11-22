<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\Explorers;

use SolutionForest\FilamentNetworkExplorer\Pages\ExplorerPage;

final class PaymentExplorerPage extends ExplorerPage
{
    public static function getExplorerId(): string
    {
        return 'payment-explorer';
    }
}
