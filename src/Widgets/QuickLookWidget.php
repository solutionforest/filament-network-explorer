<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Widgets;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;
use Livewire\Attributes\Locked;
use SolutionForest\FilamentNetworkExplorer\Actions\QuickLookAction;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookService;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Text;

/**
 * Dashboard widget: pick a node (busiest first, or by id prefix) and open
 * its quick look dialog.
 *
 * ```php
 * QuickLookWidget::make(['graph' => 'follows'])
 * ```
 */
class QuickLookWidget extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected static bool $isDiscovered = false;

    protected string $view = 'network-explorer::widgets.quick-look';

    #[Locked]
    public ?string $graph = null;

    public string $search = '';

    #[Locked]
    public int $limit = 8;

    public static function canView(): bool
    {
        return ! (NetworkExplorerPlugin::current()?->isBlockedByTenancy() ?? false)
            && app(Authorization::class)->allows();
    }

    public function getGraphName(): string
    {
        return is_string($this->graph) && $this->graph !== '' ? $this->graph : app(NetworkExplorerConfig::class)->referralGraph();
    }

    public function getHeading(): string
    {
        return Text::get('quick_look.widget_heading', ['graph' => ucfirst(str_replace('_', ' ', $this->getGraphName()))]);
    }

    /**
     * What the number beside each node counts.
     */
    public function getDescription(): ?string
    {
        $graph = $this->getGraphName();
        $graphs = app(GraphManager::class);

        if (! $graphs->has($graph)) {
            return null;
        }

        $text = Text::getOr('quick_look.metric.'.$graphs->get($graph)->kindName(), '');

        return $text === '' ? null : $text;
    }

    /**
     * @return list<array{key: string, label: string, metric: int}>
     */
    public function getNodes(): array
    {
        // Livewire updates do not re-run canView(), so check again here.
        if (! static::canView()) {
            return [];
        }

        $redact = NetworkExplorerPlugin::current()?->shouldRedactIdentifiers() ?? false;
        $codec = app(ClientIdCodec::class);
        $nodes = [];

        $found = app(QuickLookService::class)->find($this->getGraphName(), $redact ? '' : $this->search, $this->limit);
        $labels = $redact ? [] : app(GraphManager::class)->nodeCatalog()->labels(array_column($found, 'id'));

        foreach ($found as $node) {
            $nodes[] = [
                'key' => $redact ? $codec->handle($node['id']) : $node['id'],
                'label' => $redact ? $codec->label($node['id']) : ($labels[$node['id']] ?? $node['id']),
                'metric' => $node['metric'],
            ];
        }

        return $nodes;
    }

    public function canSearch(): bool
    {
        return ! (NetworkExplorerPlugin::current()?->shouldRedactIdentifiers() ?? false);
    }

    public function quickLookAction(): QuickLookAction
    {
        return QuickLookAction::make()
            ->graph(fn (): string => $this->getGraphName())
            ->node(static function (array $arguments): ?string {
                $node = $arguments['node'] ?? null;

                if (! is_string($node)) {
                    return null;
                }

                // The argument comes from the browser. A client panel only ever
                // hands out handles, so a raw id there is a guess.
                return NetworkExplorerPlugin::current()?->shouldRedactIdentifiers()
                    ? app(ClientIdCodec::class)->resolve($node)
                    : $node;
            });
    }
}
