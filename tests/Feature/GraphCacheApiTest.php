<?php

declare(strict_types=1);

use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Data\GraphCacheKey;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;

it('builds a cache key from graph, variant, panel, tenant and revision', function (): void {
    $key = GraphCacheKey::for(
        graph: 'referrals',
        variant: 'network:42',
        revision: 'rev-1',
        panel: 'admin',
        tenant: '7',
    );

    expect($key->toString())->toBe('admin:7:referrals:network:42:rev-1')
        ->and($key->tags())->toBe(['graph:referrals'])
        ->and($key->graphTag())->toBe('graph:referrals');
});

it('keeps payloads isolated per panel and tenant', function (): void {
    $cache = app(GraphCache::class);
    $payload = new GraphPayload('rev-1', 'etag-1', ['nodes' => []]);
    $key = GraphCacheKey::for('referrals', 'overview', 'rev-1', panel: 'admin', tenant: '7');

    $cache->put($key, $payload);

    expect($cache->get($key))->toBeInstanceOf(GraphPayload::class)
        ->and($cache->get(GraphCacheKey::for('referrals', 'overview', 'rev-1', panel: 'admin', tenant: '8')))->toBeNull()
        ->and($cache->get(GraphCacheKey::for('referrals', 'overview', 'rev-1', panel: 'client', tenant: '7')))->toBeNull()
        ->and($cache->get(GraphCacheKey::for('referrals', 'overview', 'rev-2', panel: 'admin', tenant: '7')))->toBeNull();
});

it('forgets every payload for a graph', function (): void {
    $cache = app(GraphCache::class);

    $first = GraphCacheKey::for('referrals', 'overview', 'rev-1');
    $second = GraphCacheKey::for('referrals', 'network:1', 'rev-1');
    $other = GraphCacheKey::for('shared-attributes', 'overview', 'rev-1');

    $cache->put($first, new GraphPayload('rev-1', 'a', []));
    $cache->put($second, new GraphPayload('rev-1', 'b', []));
    $cache->put($other, new GraphPayload('rev-1', 'c', []));

    $cache->forgetGraph('referrals');

    expect($cache->get($first))->toBeNull()
        ->and($cache->get($second))->toBeNull()
        ->and($cache->get($other))->not->toBeNull()
        ->and($cache->supportsTags())->toBeTrue();
});
