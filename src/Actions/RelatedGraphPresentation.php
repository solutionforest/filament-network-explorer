<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Actions;

/**
 * Where a related graph opens: a slide-over that mounts the explorer, or the
 * explorer page deep-linked to the node.
 */
enum RelatedGraphPresentation: string
{
    case Drawer = 'drawer';

    case Page = 'page';
}
