<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Data\GraphCacheKey;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Database\Seeders\DemoGraphSeeder;

uses(RefreshDatabase::class);

it('creates every read model table', function (): void {
    foreach (['entity_clusters', 'entity_cluster_members', 'entity_links', 'entity_attribute_links', 'referral_closure', 'referral_stats', 'network_graph_nodes', 'network_graph_networks', 'network_graph_meta', 'network_graph_insights'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Expected table [{$table}] to exist.");
    }
});

it('seeds the demo graph dataset', function (): void {
    app(DemoGraphSeeder::class)->run();

    expect(DB::table('entity_clusters')->count())->toBe(1)
        ->and(DB::table('entity_cluster_members')->count())->toBe(2)
        ->and(DB::table('entity_links')->count())->toBe(1)
        ->and(DB::table('entity_attribute_links')->count())->toBe(4)
        ->and(DB::table('referral_stats')->count())->toBe(1)
        ->and(DB::table('referral_closure')->count())->toBe(9);
});

it('runs the demo importer command', function (): void {
    $this->artisan('network-explorer:import-demo')
        ->expectsOutputToContain('Demo graph data imported.')
        ->assertSuccessful();

    expect(DB::table('entity_clusters')->count())->toBe(1);
});

it('stores and retrieves graph payloads through the cache contract', function (): void {
    $cache = app(GraphCache::class);
    $payload = new GraphPayload('rev-1', '"rev-1"', ['nodes' => []]);

    $key = GraphCacheKey::for('demo', 'graph', 'rev-1');

    expect($cache->get($key))->toBeNull();

    $cache->put($key, $payload);

    $cached = $cache->get($key);

    expect($cached)->toBeInstanceOf(GraphPayload::class)
        ->and($cached?->revision)->toBe('rev-1')
        ->and($cached?->etag)->toBe('"rev-1"')
        ->and($cached?->data)->toBe(['nodes' => []]);

    $cache->forget($key);

    expect($cache->get($key))->toBeNull();
});
