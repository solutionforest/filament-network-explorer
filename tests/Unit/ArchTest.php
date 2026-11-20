<?php

declare(strict_types=1);

arch('package source uses strict types')
    ->expect('SolutionForest\FilamentNetworkExplorer')
    ->toUseStrictTypes();

arch('package source does not use debug helpers')
    ->expect('SolutionForest\FilamentNetworkExplorer')
    ->not->toUse(['dd', 'dump', 'var_dump', 'ray']);
