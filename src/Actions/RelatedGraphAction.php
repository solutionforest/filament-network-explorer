<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Http\RelatedGraphLinks;
use SolutionForest\FilamentNetworkExplorer\Http\RelatedGraphTarget;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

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
 * It works for the `tree`, `directed` and `shared` graph each explorer is
 * configured with, and the action hides itself when the current panel does not
 * show that graph.
 */
class RelatedGraphAction extends Action
{
    protected string|Closure|null $graphName = null;

    protected GraphKind|string|Closure|null $kindName = null;

    protected string|int|Closure|null $nodeId = null;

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

        $this->label('Related graph')
            ->icon('heroicon-o-share')
            ->color('gray')
            ->modalHeading(fn (): string => 'Related graph: '.$this->displayId($this->getNodeId() ?? ''))
            ->modalWidth(Width::SevenExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->visible(fn (): bool => $this->isSupported());

        $this->drawer();
    }

    public function isAuthorized(): bool
    {
        return app(Authorization::class)->allows() && parent::isAuthorized();
    }

    public function graph(string|Closure $graph): static
    {
        $this->graphName = $graph;

        return $this;
    }

    /**
     * Pick the graph by kind: the panel's referral, follow or shared graph.
     */
    public function kind(GraphKind|string|Closure $kind): static
    {
        $this->kindName = $kind;

        return $this;
    }

    public function node(string|int|Closure $node): static
    {
        $this->nodeId = $node;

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

        return match ($kind) {
            GraphKind::Directed->value => $config->followGraph(),
            GraphKind::Shared->value => $config->sharedGraph(),
            default => $config->referralGraph(),
        };
    }

    public function getNodeId(): ?string
    {
        $value = $this->nodeId === null ? $this->getRecord() : $this->evaluate($this->nodeId);

        if ($value instanceof Model) {
            $value = $value->getKey();
        }

        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = (string) $value;

        // Client panels pass opaque handles so raw ids never reach the browser.
        if ($this->redacts() && str_starts_with($value, 'handle-')) {
            return app(ClientIdCodec::class)->resolve($value);
        }

        return $value;
    }

    public function isSupported(): bool
    {
        $plugin = $this->plugin();

        return $plugin instanceof NetworkExplorerPlugin
            && app(RelatedGraphLinks::class)->supports($this->getGraphName(), $plugin);
    }

    public function getTarget(): ?RelatedGraphTarget
    {
        $plugin = $this->plugin();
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
        $plugin = $this->plugin();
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
                ->label('Open full view')
                ->icon('heroicon-o-arrows-pointing-out')
                ->color('gray')
                ->url($target->url),
        ];
    }

    protected function displayId(string $id): string
    {
        if ($id === '') {
            return '';
        }

        return $this->redacts() ? app(ClientIdCodec::class)->redact($id) : $id;
    }

    protected function redacts(): bool
    {
        return $this->plugin()?->shouldRedactIdentifiers() ?? false;
    }

    protected function plugin(): ?NetworkExplorerPlugin
    {
        $panel = Filament::getCurrentPanel();

        if (! $panel instanceof Panel || ! $panel->hasPlugin(NetworkExplorerPlugin::ID)) {
            return null;
        }

        $plugin = $panel->getPlugin(NetworkExplorerPlugin::ID);

        return $plugin instanceof NetworkExplorerPlugin ? $plugin : null;
    }
}
