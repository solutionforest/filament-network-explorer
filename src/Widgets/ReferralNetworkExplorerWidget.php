<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Widgets;

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Facades\FilamentAsset;
use Filament\Widgets\Concerns\HasJsRenderer;
use Filament\Widgets\Widget;
use SolutionForest\FilamentNetworkExplorer\Http\EndpointUrls;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerServiceProvider;
use SolutionForest\FilamentNetworkExplorer\Pages\Concerns\InteractsWithNetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Widgets\Concerns\ReceivesFocus;

final class ReferralNetworkExplorerWidget extends Widget
{
    use HasJsRenderer;
    use InteractsWithNetworkExplorerPlugin;
    use ReceivesFocus;

    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public function getRenderer(): string
    {
        return FilamentAsset::getScriptSrc('network-explorer', NetworkExplorerServiceProvider::PACKAGE_NAME);
    }

    /**
     * @return array<string, mixed>
     */
    public function getRendererConfiguration(): array
    {
        $panel = Filament::getCurrentPanel();
        $plugin = self::networkExplorerPlugin();

        if (! $panel instanceof Panel || ! $plugin instanceof NetworkExplorerPlugin) {
            return [];
        }

        return [
            'kind' => 'referral-explorer',
            'mode' => $plugin->isClientView() ? 'client' : 'admin',
            'redact_identifiers' => $plugin->shouldRedactIdentifiers(),
            'thresholds' => [
                'shared_attributes' => $plugin->getSharedAttributeThreshold(),
                'critical' => $plugin->getCriticalSeverityThreshold(),
                'warning' => $plugin->getWarningSeverityThreshold(),
            ],
            'focus' => $this->focusConfiguration(),
            'endpoints' => (new EndpointUrls)->forPanel($panel),
        ];
    }
}
