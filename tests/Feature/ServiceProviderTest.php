<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use SolutionForest\FilamentNetworkExplorer\Contracts\EntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelEntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Support\CacheGraphCache;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\ReadModelTables;

it('loads the package configuration defaults', function (): void {
    $config = app(NetworkExplorerConfig::class);

    expect($config)->toBeInstanceOf(NetworkExplorerConfig::class)
        ->and($config->clientView())->toBeFalse()
        ->and($config->entityMapEnabled())->toBeTrue()
        ->and($config->referralExplorerEnabled())->toBeTrue()
        ->and($config->sharedAttributeThreshold())->toBe(2)
        ->and($config->maxNodesPerView())->toBe(5000)
        ->and($config->redactIdentifiers())->toBeTrue()
        ->and($config->referralGraph())->toBe('referrals')
        ->and($config->rebuildChunk())->toBe(1000)
        ->and($config->minNetworkSize())->toBe(2)
        ->and($config->incrementalLimit())->toBe(10000)
        ->and($config->insightLimit())->toBe(10)
        ->and($config->burstWindowHours())->toBe(24)
        ->and($config->burstMinSignups())->toBe(3);
});

it('observes runtime configuration changes after resolution', function (): void {
    $config = app(NetworkExplorerConfig::class);

    config()->set('network-explorer.cache.ttl', 77);

    expect($config->cacheTtl())->toBe(77);
});

it('resolves the read model table names from configuration', function (): void {
    config()->set('network-explorer.tables.entity_clusters', 'custom_clusters');

    $tables = app(NetworkExplorerConfig::class)->tables();

    expect($tables)->toBeInstanceOf(ReadModelTables::class)
        ->and($tables->entityClusters)->toBe('custom_clusters')
        ->and($tables->referralStats)->toBe('referral_stats');
});

it('binds the generic read-model sources by default', function (): void {
    expect(app(EntityGraphSource::class))->toBeInstanceOf(ReadModelEntityGraphSource::class)
        ->and(app(ReferralGraphSource::class))->toBeInstanceOf(ReadModelReferralGraphSource::class)
        ->and(app(GraphCache::class))->toBeInstanceOf(CacheGraphCache::class);
});

it('degrades gracefully when the read-model tables are absent', function (): void {
    $scope = new GraphScope;
    $entities = app(EntityGraphSource::class);
    $referrals = app(ReferralGraphSource::class);

    expect($entities->clusters($scope))->toBe([])
        ->and($entities->cluster('missing', $scope))->toBeNull()
        ->and($referrals->networks($scope))->toBe([])
        ->and($referrals->network('missing', $scope))->toBeNull()
        ->and($referrals->leaderboards(10))->toBe(['direct' => [], 'downstream' => []])
        ->and($entities->revision())->toBeString()
        ->and($referrals->revision())->toBeString();
});

it('reads configuration from the current container, as Octane requires', function (): void {
    $base = app();
    $config = app(NetworkExplorerConfig::class);
    $sandbox = clone $base;
    $sandbox->instance('config', clone $base->make('config'));

    Container::setInstance($sandbox);

    try {
        $sandbox->make('config')->set('network-explorer.cache.ttl', 91);

        expect($config->cacheTtl())->toBe(91);
    } finally {
        Container::setInstance($base);
    }
});
