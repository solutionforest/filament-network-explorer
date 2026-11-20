<?php

declare(strict_types=1);

use SolutionForest\FilamentNetworkExplorer\Contracts\DeviceGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelDeviceGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Support\CacheGraphCache;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\ReadModelTables;

it('loads the package configuration defaults', function (): void {
    $config = app(NetworkExplorerConfig::class);

    expect($config)->toBeInstanceOf(NetworkExplorerConfig::class)
        ->and($config->clientView())->toBeFalse()
        ->and($config->deviceMapEnabled())->toBeTrue()
        ->and($config->referralExplorerEnabled())->toBeTrue()
        ->and($config->sharedAccountThreshold())->toBe(2)
        ->and($config->maxNodesPerView())->toBe(5000)
        ->and($config->redactIdentifiers())->toBeTrue();
});

it('resolves the read model table names from configuration', function (): void {
    config()->set('network-explorer.tables.device_clusters', 'custom_clusters');

    $tables = app(NetworkExplorerConfig::class)->tables();

    expect($tables)->toBeInstanceOf(ReadModelTables::class)
        ->and($tables->deviceClusters)->toBe('custom_clusters')
        ->and($tables->referralStats)->toBe('referral_stats');
});

it('binds the generic read-model sources by default', function (): void {
    expect(app(DeviceGraphSource::class))->toBeInstanceOf(ReadModelDeviceGraphSource::class)
        ->and(app(ReferralGraphSource::class))->toBeInstanceOf(ReadModelReferralGraphSource::class)
        ->and(app(GraphCache::class))->toBeInstanceOf(CacheGraphCache::class);
});

it('degrades gracefully when the read-model tables are absent', function (): void {
    $scope = new GraphScope;
    $devices = app(DeviceGraphSource::class);
    $referrals = app(ReferralGraphSource::class);

    expect($devices->clusters($scope))->toBe([])
        ->and($devices->cluster('missing', $scope))->toBeNull()
        ->and($referrals->networks($scope))->toBe([])
        ->and($referrals->network('missing', $scope))->toBeNull()
        ->and($referrals->leaderboards(10))->toBe(['direct' => [], 'downstream' => []])
        ->and($devices->revision())->toBeString()
        ->and($referrals->revision())->toBeString();
});
