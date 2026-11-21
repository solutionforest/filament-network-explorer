<?php

declare(strict_types=1);

use Filament\Panel;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\EntityRelationshipMap as ClientEntityRelationshipMap;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\ReferralNetworkExplorer as ClientReferralNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\EntityRelationshipMap;
use SolutionForest\FilamentNetworkExplorer\Pages\ReferralNetworkExplorer;

it('exposes a stable plugin id', function (): void {
    expect(NetworkExplorerPlugin::make()->getId())->toBe(NetworkExplorerPlugin::ID);
});

it('registers the administrative pages by default', function (): void {
    $panel = Panel::make()->id('admin');
    $panel->plugin(NetworkExplorerPlugin::make());

    expect($panel->getPages())
        ->toContain(EntityRelationshipMap::class)
        ->toContain(ReferralNetworkExplorer::class)
        ->not->toContain(ClientEntityRelationshipMap::class);
});

it('registers the scoped client pages when client view is enabled', function (): void {
    $panel = Panel::make()->id('client');
    $panel->plugin(NetworkExplorerPlugin::make()->clientView());

    expect($panel->getPages())
        ->toContain(ClientEntityRelationshipMap::class)
        ->toContain(ClientReferralNetworkExplorer::class)
        ->not->toContain(EntityRelationshipMap::class);
});

it('can disable each explorer independently', function (): void {
    $panel = Panel::make()->id('admin');
    $panel->plugin(
        NetworkExplorerPlugin::make()
            ->entityMap(false)
            ->referralExplorer(true),
    );

    expect($panel->getPages())
        ->not->toContain(EntityRelationshipMap::class)
        ->toContain(ReferralNetworkExplorer::class);
});

it('can disable every explorer', function (): void {
    $panel = Panel::make()->id('admin');
    $panel->plugin(
        NetworkExplorerPlugin::make()
            ->entityMap(false)
            ->referralExplorer(false)
            ->followExplorer(false)
            ->sharedExplorer(false),
    );

    expect($panel->getPages())->toBe([]);
});

it('keeps configuration isolated between panels', function (): void {
    $admin = Panel::make()->id('admin');
    $client = Panel::make()->id('client');

    $admin->plugin(NetworkExplorerPlugin::make());
    $client->plugin(NetworkExplorerPlugin::make()->clientView());

    $adminPlugin = $admin->getPlugin(NetworkExplorerPlugin::ID);
    $clientPlugin = $client->getPlugin(NetworkExplorerPlugin::ID);

    expect($adminPlugin)->toBeInstanceOf(NetworkExplorerPlugin::class)
        ->and($clientPlugin)->toBeInstanceOf(NetworkExplorerPlugin::class)
        ->and($adminPlugin)->not->toBe($clientPlugin);

    if (! $adminPlugin instanceof NetworkExplorerPlugin || ! $clientPlugin instanceof NetworkExplorerPlugin) {
        return;
    }

    expect($adminPlugin->isClientView())->toBeFalse()
        ->and($clientPlugin->isClientView())->toBeTrue()
        ->and($adminPlugin->shouldRedactIdentifiers())->toBeFalse()
        ->and($clientPlugin->shouldRedactIdentifiers())->toBeTrue();
});

it('applies fluent navigation and cache setters', function (): void {
    $plugin = NetworkExplorerPlugin::make()
        ->navigationGroup('Fraud')
        ->navigationIcon('heroicon-o-shield-exclamation')
        ->navigationSort(42)
        ->cacheTtl(120)
        ->sharedAttributeThreshold(5)
        ->maxNodesPerView(250);

    expect($plugin->getNavigationGroup())->toBe('Fraud')
        ->and($plugin->getNavigationIcon())->toBe('heroicon-o-shield-exclamation')
        ->and($plugin->getNavigationSort())->toBe(42)
        ->and($plugin->getCacheTtl())->toBe(120)
        ->and($plugin->getSharedAttributeThreshold())->toBe(5)
        ->and($plugin->getMaxNodesPerView())->toBe(250);
});

it('falls back to the package config values', function (): void {
    config()->set('network-explorer.client_view', true);
    config()->set('network-explorer.views.entity_map', false);
    config()->set('network-explorer.cache.ttl', 45);

    $plugin = NetworkExplorerPlugin::make();

    expect($plugin->isClientView())->toBeTrue()
        ->and($plugin->hasEntityMap())->toBeFalse()
        ->and($plugin->getCacheTtl())->toBe(45);
});

it('restricts the registered pages to the named graphs', function (): void {
    $panel = Panel::make()->id('admin');
    $plugin = NetworkExplorerPlugin::make()->graphs(['referrals']);
    $panel->plugin($plugin);

    expect($plugin->getGraphs())->toBe(['referrals'])
        ->and($plugin->hasReferralExplorer())->toBeTrue()
        ->and($plugin->hasEntityMap())->toBeFalse()
        ->and($panel->getPages())->toContain(ReferralNetworkExplorer::class)
        ->not->toContain(EntityRelationshipMap::class);
});

it('lists the bundled graphs from configuration by default', function (): void {
    expect(NetworkExplorerPlugin::make()->getGraphs())
        ->toBe(['referrals', 'shared-attributes']);
});
