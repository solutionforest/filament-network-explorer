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
use SolutionForest\FilamentNetworkExplorer\Http\QuickLookUrls;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLook;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookService;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * A dialog with one node's nearest relationships, key numbers and yearly
 * activity, plus a link to the full explorer view.
 *
 * ```php
 * // Table row action: the record key is the node id.
 * QuickLookAction::make()->graph('referrals')
 *
 * // Any other id source.
 * QuickLookAction::make()->graph('follows')->node(fn (User $record) => $record->uuid)
 * ```
 */
class QuickLookAction extends Action
{
    protected string|Closure|null $graphName = null;

    protected string|int|Closure|null $nodeId = null;

    protected int|Closure $relationLimit = QuickLookService::DEFAULT_LIMIT;

    public static function getDefaultName(): ?string
    {
        return 'quickLook';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Quick look')
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->modalHeading(fn (): string => 'Quick look: '.$this->displayId($this->getNodeId() ?? ''))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(fn (): View => $this->renderQuickLook());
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

    public function node(string|int|Closure $node): static
    {
        $this->nodeId = $node;

        return $this;
    }

    public function relationLimit(int|Closure $limit): static
    {
        $this->relationLimit = $limit;

        return $this;
    }

    public function getGraphName(): string
    {
        $graph = $this->evaluate($this->graphName);

        return is_string($graph) && $graph !== '' ? $graph : app(NetworkExplorerConfig::class)->referralGraph();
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

    public function getQuickLook(): ?QuickLook
    {
        if (! app(Authorization::class)->allows()) {
            return null;
        }

        $node = $this->getNodeId();
        $limit = $this->evaluate($this->relationLimit);

        return $node === null ? null : app(QuickLookService::class)->look($this->getGraphName(), $node, is_int($limit) ? $limit : QuickLookService::DEFAULT_LIMIT);
    }

    protected function renderQuickLook(): View
    {
        $look = $this->getQuickLook();
        $plugin = $this->plugin();

        return view('network-explorer::quick-look', [
            'look' => $look,
            'display' => fn (string $id): string => $this->displayId($id),
            'fullUrl' => $look instanceof QuickLook && $plugin instanceof NetworkExplorerPlugin
                ? app(QuickLookUrls::class)->fullView($look, $plugin)
                : null,
        ]);
    }

    protected function displayId(string $id): string
    {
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
