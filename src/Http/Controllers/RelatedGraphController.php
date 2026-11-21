<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Controllers;

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use SolutionForest\FilamentNetworkExplorer\Http\RelatedGraphLinks;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * One-off redirect from a host resource row to the explorer focused on that
 * node. Resolving the focus id here keeps the table action URL free of
 * read-model queries, so rendering a table never runs one query per row.
 */
final class RelatedGraphController
{
    public function __construct(
        private readonly RelatedGraphLinks $links,
        private readonly NetworkExplorerConfig $config,
        private readonly ClientIdCodec $codec,
    ) {}

    public function open(Request $request, string $graph, string $node): RedirectResponse
    {
        $plugin = $this->plugin();

        $ability = $this->config->authorizationAbility();

        if ($ability !== null && Gate::denies($ability)) {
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
        $panel = Filament::getCurrentPanel();

        if (! $panel instanceof Panel || ! $panel->hasPlugin(NetworkExplorerPlugin::ID)) {
            abort(404);
        }

        $plugin = $panel->getPlugin(NetworkExplorerPlugin::ID);

        if (! $plugin instanceof NetworkExplorerPlugin) {
            abort(404);
        }

        return $plugin;
    }
}
