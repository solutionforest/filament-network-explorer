<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use SolutionForest\FilamentNetworkExplorer\Http\RelatedGraphLinks;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;

/**
 * One-off redirect from a host resource row to the explorer focused on that
 * node. Resolving the focus id here keeps the table action URL free of
 * read-model queries, so rendering a table never runs one query per row.
 */
final class RelatedGraphController
{
    public function __construct(
        private readonly RelatedGraphLinks $links,
        private readonly Authorization $authorization,
        private readonly ClientIdCodec $codec,
    ) {}

    public function open(Request $request, string $graph, string $node): RedirectResponse
    {
        $plugin = $this->plugin();

        if (! $this->authorization->allows()) {
            abort(403);
        }

        $nodeId = $plugin->shouldRedactIdentifiers()
            ? $this->codec->resolve($node)
            : $node;

        if ($nodeId === null) {
            abort(404);
        }

        $target = $this->links->targetFor($graph, $nodeId, $plugin);

        if ($target === null) {
            abort(404);
        }

        return redirect()->to($target->url);
    }

    private function plugin(): NetworkExplorerPlugin
    {
        return NetworkExplorerPlugin::current() ?? abort(404);
    }
}
