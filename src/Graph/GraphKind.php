<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Graph;

/**
 * The three built-in graph shapes.
 *
 * - `tree` — every node has at most one parent (who invited whom).
 * - `directed` — many-to-many with a direction, cycles allowed (who follows whom).
 * - `shared` — nodes linked by what they share, weighted by how much.
 */
enum GraphKind: string
{
    case Tree = 'tree';

    case Directed = 'directed';

    case Shared = 'shared';
}
