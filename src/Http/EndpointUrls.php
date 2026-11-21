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
     * @return array{overview: string, cluster: string, network: string, entity_attributes: string, search: string, follow_overview: string, follow_ego: string, shared_overview: string, shared_group: string}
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
            'follow_overview' => route($prefix.'follows.overview'),
            'follow_ego' => route($prefix.'follows.ego', ['person' => '__PERSON__']),
            'shared_overview' => route($prefix.'shared.overview'),
            'shared_group' => route($prefix.'shared.groups.show', ['group' => '__GROUP__']),
        ];
    }
}
