<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Contracts;

use SolutionForest\FilamentNetworkExplorer\Data\GraphInsights;

/**
 * Optional extension point for graphs that expose cached overview insights.
 *
 * Implementations return values already computed by their rebuild, never a
 * per-request graph walk.
 */
interface GraphInsightSource
{
    public function insights(): GraphInsights;
}
