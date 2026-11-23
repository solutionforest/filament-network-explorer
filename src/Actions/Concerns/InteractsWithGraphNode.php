<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Actions\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;

/**
 * The graph, the node and the privacy rules shared by the graph actions.
 */
trait InteractsWithGraphNode
{
    protected string|Closure|null $graphName = null;

    protected string|int|Closure|null $nodeId = null;

    public function graph(string|Closure $graph): static
    {
        $this->graphName = $graph;

        return $this;
    }

    /**
     * The node id. Defaults to the key of the record.
     */
    public function node(string|int|Closure $node): static
    {
        $this->nodeId = $node;

        return $this;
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

    public function isAuthorized(): bool
    {
        return ! (NetworkExplorerPlugin::current()?->isBlockedByTenancy() ?? false)
            && app(Authorization::class)->allows()
            && parent::isAuthorized();
    }

    protected function displayId(string $id): string
    {
        if ($id !== '' && $this->redacts()) {
            return app(ClientIdCodec::class)->label($id);
        }

        return app(GraphManager::class)->nodeCatalog()->label($id) ?? $id;
    }

    protected function redacts(): bool
    {
        return NetworkExplorerPlugin::current()?->shouldRedactIdentifiers() ?? false;
    }
}
