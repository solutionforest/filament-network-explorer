<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Widgets;

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\RawJs;
use Filament\Widgets\Concerns\HasJsRenderer;
use Filament\Widgets\Widget;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Http\EndpointUrls;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerServiceProvider;
use SolutionForest\FilamentNetworkExplorer\Support\Authorization;
use SolutionForest\FilamentNetworkExplorer\Support\Text;
use SolutionForest\FilamentNetworkExplorer\Widgets\Concerns\ReceivesFocus;

/**
 * The graph of one explorer, usable on a dashboard, a page or in a slide-over.
 *
 * Override `getRenderer()` to draw a custom explorer with your own module.
 */
abstract class ExplorerWidget extends Widget
{
    use HasJsRenderer;
    use ReceivesFocus;

    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    abstract public static function getExplorerId(): string;

    public static function canView(): bool
    {
        return (NetworkExplorerPlugin::current()?->isExplorerEnabled(static::getExplorerId()) ?? false)
            && app(Authorization::class)->allows();
    }

    public function getRenderer(): string|RawJs|null
    {
        $src = FilamentAsset::getScriptSrc('network-explorer', NetworkExplorerServiceProvider::PACKAGE_NAME);
        $path = public_path('js/'.NetworkExplorerServiceProvider::PACKAGE_NAME.'/network-explorer.js');
        $stamp = is_file($path) ? filemtime($path) : false;

        return $stamp === false ? $src : $src.'&t='.$stamp;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRendererConfiguration(): array
    {
        $panel = Filament::getCurrentPanel();
        $plugin = NetworkExplorerPlugin::current();

        if (! $panel instanceof Panel || ! $plugin instanceof NetworkExplorerPlugin) {
            return [];
        }

        $translations = Text::block('frontend');
        $columns = app(GraphManager::class)->nodeCatalog()->searchColumns();
        $search = $translations['search'] ?? null;

        if ($columns !== [] && is_array($search)) {
            $search['people'] = Text::get('frontend.search.people_columns', [
                'columns' => implode(', ', $columns),
            ]);
            $translations['search'] = $search;
        }

        return [
            'kind' => static::getExplorerId(),
            'graph' => $plugin->getExplorer(static::getExplorerId())?->getGraph(),
            'node_search' => ! app(GraphManager::class)->nodeCatalog()->isEmpty(),
            'mode' => $plugin->isClientView() ? 'client' : 'admin',
            'redact_identifiers' => $plugin->shouldRedactIdentifiers(),
            'thresholds' => [
                'shared_attributes' => $plugin->getSharedAttributeThreshold(),
                'critical' => $plugin->getCriticalSeverityThreshold(),
                'warning' => $plugin->getWarningSeverityThreshold(),
            ],
            'focus' => $this->focusConfiguration(),
            'translations' => $translations,
            'endpoints' => (new EndpointUrls)->forPanel($panel),
        ];
    }
}
