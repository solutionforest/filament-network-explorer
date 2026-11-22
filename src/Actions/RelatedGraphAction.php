<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use SolutionForest\FilamentNetworkExplorer\Actions\Concerns\InteractsWithGraphNode;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Http\RelatedGraphLinks;
use SolutionForest\FilamentNetworkExplorer\Http\RelatedGraphTarget;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Text;

/**
 * Open one node's relationship graph from any table row.
 *
 * ```php
 * // Slide-over: mounts the explorer focused on this row.
 * RelatedGraphAction::make()->graph('follows')
 *
 * // Page: the explorer deep-linked with `?focus=`.
 * RelatedGraphAction::make('openFollowGraph')->graph('follows')->page()
 *
 * // Pick by kind instead of graph name.
 * RelatedGraphAction::make()->kind('directed')
 *
 * // Another id source.
 * RelatedGraphAction::make()->graph('referrals')->node(fn (User $record) => $record->uuid)
 * ```
 *
 * It works for every explorer with a kind, including your own, and hides
 * itself when the current panel does not show that graph.
 */
class RelatedGraphAction extends Action
{
    use InteractsWithGraphNode;

    protected GraphKind|string|Closure|null $kindName = null;

    protected RelatedGraphPresentation $presentation = RelatedGraphPresentation::Drawer;

    private ?string $resolvedKey = null;

    private ?RelatedGraphTarget $target = null;

    public static function getDefaultName(): ?string
    {
        return 'relatedGraph';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(fn (): string => Text::get('related_graph.label'))
            ->icon(Heroicon::OutlinedShare)
            ->color('gray')
            ->modalHeading(fn (): string => Text::get('related_graph.heading', ['id' => $this->displayId($this->getNodeId() ?? '')]))
            ->modalWidth(Width::SevenExtraLarge)
            ->modalAutofocus(false)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(fn (): string => Text::get('close'))
            ->visible(fn (): bool => $this->isSupported());

        $this->drawer();
    }

    /**
     * Pick the graph by kind: the panel's referral, follow or shared graph.
     */
    public function kind(GraphKind|string|Closure $kind): static
    {
        $this->kindName = $kind;

        return $this;
    }

    /**
     * Open in a slide-over (the default).
     */
    public function drawer(bool $condition = true): static
    {
        if (! $condition) {
            return $this->page();
        }

        $this->presentation = RelatedGraphPresentation::Drawer;

        return $this
            ->url(null)
            ->slideOver()
            ->modalContent(fn (): View => $this->renderDrawer())
            ->extraModalFooterActions(fn (): array => $this->footerActions());
    }

    /**
     * Navigate to the explorer page focused on the node.
     */
    public function page(bool $condition = true): static
    {
        if (! $condition) {
            return $this->drawer();
        }

        $this->presentation = RelatedGraphPresentation::Page;

        return $this
            ->modalContent(null)
            ->extraModalFooterActions([])
            ->slideOver(false)
            ->url(fn (): ?string => $this->getPageUrl());
    }

    public function getPresentation(): RelatedGraphPresentation
    {
        return $this->presentation;
    }

    public function getGraphName(): string
    {
        $graph = $this->evaluate($this->graphName);

        if (is_string($graph) && $graph !== '') {
            return $graph;
        }

        $kind = $this->evaluate($this->kindName);
        $kind = $kind instanceof GraphKind ? $kind->value : $kind;
        $config = app(NetworkExplorerConfig::class);

        foreach (NetworkExplorerPlugin::current()?->getEnabledExplorers() ?? [] as $explorer) {
            if ($kind !== null && $explorer->getKind() === $kind) {
                return $explorer->getGraph();
            }
        }

        return match ($kind) {
            GraphKind::Directed->value => $config->followGraph(),
            GraphKind::Shared->value => $config->sharedGraph(),
            default => $config->referralGraph(),
        };
    }

    public function isSupported(): bool
    {
        $plugin = NetworkExplorerPlugin::current();

        return $plugin instanceof NetworkExplorerPlugin
            && app(RelatedGraphLinks::class)->supports($this->getGraphName(), $plugin);
    }

    public function getTarget(): ?RelatedGraphTarget
    {
        $plugin = NetworkExplorerPlugin::current();
        $node = $this->getNodeId();

        if (! $plugin instanceof NetworkExplorerPlugin || $node === null || ! app(Authorization::class)->allows()) {
            return null;
        }

        $key = $this->getGraphName().'|'.$node.'|'.($plugin->isClientView() ? 'client' : 'admin');

        if ($this->resolvedKey === $key) {
            return $this->target;
        }

        $this->resolvedKey = $key;
        $this->target = app(RelatedGraphLinks::class)->targetFor($this->getGraphName(), $node, $plugin);

        return $this->target;
    }

    public function getPageUrl(): ?string
    {
        $plugin = NetworkExplorerPlugin::current();
        $node = $this->getNodeId();

        if (! $plugin instanceof NetworkExplorerPlugin || $node === null) {
            return null;
        }

        return app(RelatedGraphLinks::class)->routeFor($this->getGraphName(), $node, $plugin);
    }

    protected function renderDrawer(): View
    {
        return view('network-explorer::related-graph', [
            'target' => $this->getTarget(),
        ]);
    }

    /**
     * @return list<Action>
     */
    protected function footerActions(): array
    {
        $target = $this->getTarget();

        if (! $target instanceof RelatedGraphTarget) {
            return [];
        }

        return [
            Action::make('openFullView')
                ->label(Text::get('open_full_view'))
                ->icon(Heroicon::OutlinedArrowsPointingOut)
                ->color('gray')
                ->url($target->url),
        ];
    }
}
