<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Widgets;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;
use SolutionForest\FilamentNetworkExplorer\Actions\QuickLookAction;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\InteractsWithNetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookService;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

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
    use InteractsWithNetworkExplorerPlugin;
    use InteractsWithSchemas;

    protected static bool $isDiscovered = false;

    protected string $view = 'network-explorer::widgets.quick-look';

    public ?string $graph = null;

    public string $search = '';

    public int $limit = 8;

    public function getGraphName(): string
    {
        return is_string($this->graph) && $this->graph !== '' ? $this->graph : app(NetworkExplorerConfig::class)->referralGraph();
    }

    public function getHeading(): string
    {
        return 'Quick look · '.ucfirst(str_replace(['-', '_'], ' ', $this->getGraphName()));
    }

    /**
     * @return list<array{key: string, label: string, metric: int}>
     */
    public function getNodes(): array
    {
        $redact = self::networkExplorerPlugin()?->shouldRedactIdentifiers() ?? false;
        $codec = app(ClientIdCodec::class);
        $nodes = [];

        foreach (app(QuickLookService::class)->find($this->getGraphName(), $redact ? '' : $this->search, $this->limit) as $node) {
            $nodes[] = [
                'key' => $redact ? $codec->handle($node['id']) : $node['id'],
                'label' => $redact ? $codec->redact($node['id']) : $node['id'],
                'metric' => $node['metric'],
            ];
        }

        return $nodes;
    }

    public function canSearch(): bool
    {
        return ! (self::networkExplorerPlugin()?->shouldRedactIdentifiers() ?? false);
    }

    public function quickLookAction(): QuickLookAction
    {
        return QuickLookAction::make()
            ->graph(fn (): string => $this->getGraphName())
            ->node(static function (array $arguments): ?string {
                $node = $arguments['node'] ?? null;

                return is_string($node) ? $node : null;
            });
    }
}
