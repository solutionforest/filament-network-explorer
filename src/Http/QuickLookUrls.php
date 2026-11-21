<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http;

use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook;

/**
 * "Open full view" links from a quick look into the matching explorer page,
 * deep-linked with `?focus=` to the node's network, ego view or group.
 */
final class QuickLookUrls
{
    public function __construct(private readonly RelatedGraphLinks $links) {}

    public function fullView(QuickLook $look, NetworkExplorerPlugin $plugin): ?string
    {
        $focus = match ($look->kind) {
            GraphKind::Directed->value => $look->nodeId,
            GraphKind::Tree->value, GraphKind::Shared->value => $look->groupId,
            default => null,
        };

        if ($focus === null) {
            return null;
        }

        return $this->links->targetFromFocus($look->graph, $look->kind, $focus, $plugin)?->url;
    }
}
