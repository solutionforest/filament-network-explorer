<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http;

use Filament\Panel;

/**
 * Resolves the panel-scoped data endpoint URLs passed to the JS renderer.
 */
final class EndpointUrls
{
    /**
     * @return array{overview: string, network: string, device_accounts: string, search: string}
     */
    public function forPanel(Panel $panel): array
    {
        $prefix = 'filament.'.$panel->getId().'.network-explorer.';

        return [
            'overview' => route($prefix.'overview'),
            'network' => route($prefix.'networks.show', ['network' => '__NETWORK__']),
            'device_accounts' => route($prefix.'devices.accounts', ['device' => '__DEVICE__']),
            'search' => route($prefix.'search'),
        ];
    }
}
