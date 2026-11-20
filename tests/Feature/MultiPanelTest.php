<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\EntityRelationshipMap as ClientEntityRelationshipMap;
use SolutionForest\FilamentNetworkExplorer\Pages\Client\ReferralNetworkExplorer as ClientReferralNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\EntityRelationshipMap;
use SolutionForest\FilamentNetworkExplorer\Pages\ReferralNetworkExplorer;

it('registers a plugin instance on each configured panel', function (): void {
    $admin = Filament::getPanel('admin');
    $client = Filament::getPanel('client');

    expect($admin->getPlugin(NetworkExplorerPlugin::ID))->toBeInstanceOf(NetworkExplorerPlugin::class)
        ->and($client->getPlugin(NetworkExplorerPlugin::ID))->toBeInstanceOf(NetworkExplorerPlugin::class);
});

it('authorizes only the pages that match the panel mode', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(EntityRelationshipMap::canAccess())->toBeTrue()
        ->and(ReferralNetworkExplorer::canAccess())->toBeTrue()
        ->and(ClientEntityRelationshipMap::canAccess())->toBeFalse()
        ->and(ClientReferralNetworkExplorer::canAccess())->toBeFalse();

    Filament::setCurrentPanel(Filament::getPanel('client'));

    expect(ClientEntityRelationshipMap::canAccess())->toBeTrue()
        ->and(ClientReferralNetworkExplorer::canAccess())->toBeTrue()
        ->and(EntityRelationshipMap::canAccess())->toBeFalse()
        ->and(ReferralNetworkExplorer::canAccess())->toBeFalse();
});

it('denies access when the current panel has no network explorer plugin', function (): void {
    Filament::setCurrentPanel(null);

    expect(EntityRelationshipMap::canAccess())->toBeFalse()
        ->and(ClientEntityRelationshipMap::canAccess())->toBeFalse();
});
