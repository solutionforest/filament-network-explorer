<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\Explorers;

use SolutionForest\FilamentNetworkExplorer\Widgets\ExplorerWidget;

final class PaymentExplorerWidget extends ExplorerWidget
{
    public static function getExplorerId(): string
    {
        return 'payment-explorer';
    }

    public function getRenderer(): string
    {
        return '/js/payments.js';
    }
}
