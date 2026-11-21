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
     * @return array{overview: string, cluster: string, network: string, entity_attributes: string, search: string}
     */
    public function forPanel(Panel $panel): array
    {
        $prefix = 'filament.'.$panel->getId().'.network-explorer.';

        return [
            'overview' => route($prefix.'overview'),
            'cluster' => route($prefix.'clusters.show', ['cluster' => '__CLUSTER__']),
            'network' => route($prefix.'networks.show', ['network' => '__NETWORK__']),
            'entity_attributes' => route($prefix.'entities.attributes', ['entity' => '__ENTITY__']),
            'search' => route($prefix.'search'),
        ];
    }
}
