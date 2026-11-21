<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http;

use Filament\Facades\Filament;
use Filament\Panel;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Pages;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookService;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Widgets\FollowingNetworkExplorerWidget;
use SolutionForest\FilamentNetworkExplorer\Widgets\ReferralNetworkExplorerWidget;
use SolutionForest\FilamentNetworkExplorer\Widgets\SharedNetworkExplorerWidget;

/**
 * Turns a graph name and node id into the explorer page deep link and the
 * widget configuration a slide-over mounts.
 *
 * Only the graph each explorer is configured with can be opened, because the
 * bundled data endpoints read that graph. Tree and shared explorers focus a
 * network or group, so a node id is resolved through the read model first.
 */
final class RelatedGraphLinks
{
    public function __construct(
        private readonly NetworkExplorerConfig $config,
        private readonly ClientIdCodec $codec,
        private readonly GraphManager $graphs,
        private readonly QuickLookService $lookups,
    ) {}

    public function supports(string $graph, NetworkExplorerPlugin $plugin): bool
    {
        if (! $this->graphs->has($graph)) {
            return false;
        }

        return match ($this->graphs->get($graph)->kindName()) {
            GraphKind::Tree->value => $plugin->hasReferralExplorer() && $graph === $this->config->referralGraph(),
            GraphKind::Directed->value => $plugin->hasFollowExplorer() && $graph === $this->config->followGraph(),
            GraphKind::Shared->value => $plugin->hasSharedExplorer() && $graph === $this->config->sharedGraph(),
            default => false,
        };
    }

    /**
     * The redirect route for the page presentation. No read-model query, so it
     * is safe to build once per table row.
     */
    public function routeFor(string $graph, string $node, NetworkExplorerPlugin $plugin): ?string
    {
        $panel = $this->panel();

        if (! $panel instanceof Panel || trim($node) === '' || ! $this->supports($graph, $plugin)) {
            return null;
        }

        return route('filament.'.$panel->getId().'.network-explorer.related', [
            'graph' => $graph,
            'node' => $this->display($node, $plugin),
        ]);
    }

    public function targetFor(string $graph, string $node, NetworkExplorerPlugin $plugin): ?RelatedGraphTarget
    {
        if (! $this->supports($graph, $plugin) || trim($node) === '') {
            return null;
        }

        $focus = $this->lookups->focusId($graph, $node);

        if ($focus === null) {
            return null;
        }

        return $this->target($graph, $this->graphs->get($graph)->kindName(), $focus, $plugin);
    }

    public function targetFromFocus(string $graph, string $kind, string $focus, NetworkExplorerPlugin $plugin): ?RelatedGraphTarget
    {
        if (! $this->supports($graph, $plugin) || $this->graphs->get($graph)->kindName() !== $kind) {
            return null;
        }

        return $this->target($graph, $kind, $focus, $plugin);
    }

    private function target(string $graph, string $kind, string $focus, NetworkExplorerPlugin $plugin): RelatedGraphTarget
    {
        $client = $plugin->isClientView();

        [$page, $widget] = match ($kind) {
            GraphKind::Directed->value => [
                $client ? Pages\Client\FollowingNetworkExplorer::class : Pages\FollowingNetworkExplorer::class,
                FollowingNetworkExplorerWidget::class,
            ],
            GraphKind::Shared->value => [
                $client ? Pages\Client\SharedNetworkExplorer::class : Pages\SharedNetworkExplorer::class,
                SharedNetworkExplorerWidget::class,
            ],
            default => [
                $client ? Pages\Client\ReferralNetworkExplorer::class : Pages\ReferralNetworkExplorer::class,
                ReferralNetworkExplorerWidget::class,
            ],
        };

        $displayFocus = $this->display($focus, $plugin);

        return new RelatedGraphTarget(
            graph: $graph,
            kind: $kind,
            focus: $focus,
            displayFocus: $displayFocus,
            page: $page,
            widget: $widget,
            url: $page::getUrl(['focus' => $displayFocus]),
        );
    }

    private function display(string $id, NetworkExplorerPlugin $plugin): string
    {
        return $plugin->shouldRedactIdentifiers() ? $this->codec->handle($id) : $id;
    }

    private function panel(): ?Panel
    {
        $panel = Filament::getCurrentPanel();

        return $panel instanceof Panel ? $panel : null;
    }
}
