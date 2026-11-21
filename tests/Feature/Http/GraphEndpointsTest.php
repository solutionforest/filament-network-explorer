<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Data\GraphCacheKey;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Database\Seeders\DemoGraphSeeder;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;
use SolutionForest\FilamentNetworkExplorer\Widgets\EntityRelationshipMapWidget;
use SolutionForest\FilamentNetworkExplorer\Widgets\ReferralNetworkExplorerWidget;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app(DemoGraphSeeder::class)->run();

    $this->actingAs(new User);
});

it('serves the admin overview payload', function (): void {
    $response = $this->getJson('/admin/network-explorer/overview');

    $response->assertOk()
        ->assertJsonPath('mode', 'admin')
        ->assertJsonPath('redact_identifiers', false)
        ->assertJsonPath('entity_map.totals.clusters', 1)
        ->assertJsonPath('entity_map.totals.entities', 2)
        ->assertJsonPath('entity_map.totals.attributes', 3)
        ->assertJsonPath('entity_map.clusters.0.id', 'demo-cluster-1')
        ->assertJsonPath('entity_map.clusters.0.entity_count', 2)
        ->assertJsonPath('referral.totals.networks', 1)
        ->assertJsonPath('referral.totals.users', 4)
        ->assertJsonPath('referral.networks.0.id', 'demo-network-1')
        ->assertJsonPath('referral.networks.0.self_ref', 1)
        ->assertJsonPath('referral.networks.0.on_entity', 3)
        ->assertJsonStructure([
            'entity_map' => ['clusters', 'totals'],
            'referral' => ['networks', 'leaderboards' => ['direct', 'downstream'], 'totals'],
        ]);

    expect($response->json('entity_map.clusters.0'))
        ->not->toHaveKey('entities')
        ->not->toHaveKey('edges');
});

it('serves an entity cluster on demand', function (): void {
    $response = $this->getJson('/admin/network-explorer/clusters/demo-cluster-1');

    $response->assertOk()
        ->assertJsonPath('cluster.id', 'demo-cluster-1')
        ->assertJsonPath('cluster.entities.0.fingerprint', 'demo-fingerprint-a')
        ->assertJsonPath('cluster.edges.0', [0, 1, 1]);
});

it('serves a referral network with integer edge indexes', function (): void {
    $response = $this->getJson('/admin/network-explorer/networks/demo-network-1');

    $response->assertOk()
        ->assertJsonPath('summary.id', 'demo-network-1')
        ->assertJsonPath('summary.size', 4)
        ->assertJsonCount(4, 'nodes')
        ->assertJsonCount(3, 'edges')
        ->assertJsonPath('nodes.0.id', 'demo-user-1')
        ->assertJsonPath('nodes.0.depth', null)
        ->assertJsonPath('nodes.0.dir', 2)
        ->assertJsonPath('nodes.0.tot', 3)
        ->assertJsonPath('edges.0', [0, 1])
        ->assertJsonPath('nodes.0.ent', true)
        ->assertJsonPath('nodes.2.id', 'demo-user-4')
        ->assertJsonPath('nodes.2.self', true);

    $edges = $response->json('edges');

    expect($edges)->each(fn ($edge) => $edge->toHaveCount(2));
});

it('serves entity ring attributes', function (): void {
    $this->getJson('/admin/network-explorer/entities/demo-entity-a/attributes')
        ->assertOk()
        ->assertJsonPath('entity.id', 'demo-entity-a')
        ->assertJsonPath('entity.fingerprint', 'demo-fingerprint-a')
        ->assertJsonPath('attributes', ['demo-user-1', 'demo-user-2']);
});

it('searches server-side', function (): void {
    $this->getJson('/admin/network-explorer/search?q=demo-entity')
        ->assertOk()
        ->assertJsonPath('results.0.type', 'entity')
        ->assertJsonPath('results.0.id', 'demo-entity-a')
        ->assertJsonPath('results.0.label', 'Pixel 8');

    $this->getJson('/admin/network-explorer/search?q=demo-network')
        ->assertOk()
        ->assertJsonFragment(['type' => 'network', 'id' => 'demo-network-1']);

    $this->getJson('/admin/network-explorer/search?q=demo-user-4')
        ->assertOk()
        ->assertJsonPath('results.0.type', 'user')
        ->assertJsonPath('results.0.id', 'demo-user-4');
});

it('redacts and handles identifiers on the client panel', function (): void {
    $overview = $this->getJson('/client/network-explorer/overview');

    $overview->assertOk()
        ->assertJsonPath('mode', 'client')
        ->assertJsonPath('redact_identifiers', true);

    $cluster = $overview->json('entity_map.clusters.0');

    expect($cluster['id'])->toStartWith('handle-')
        ->and($cluster['id'])->not->toContain('demo-cluster-1')
        ->and($cluster)->not->toHaveKey('entities');

    expect($overview->json('referral.leaderboards.direct.0.id'))->toStartWith('redacted-')
        ->and($overview->json('referral.leaderboards.downstream.0.id'))->toStartWith('redacted-');

    $clusterPayload = $this->getJson('/client/network-explorer/clusters/'.$cluster['id']);

    $clusterPayload->assertOk();

    $entity = $clusterPayload->json('cluster.entities.0');

    expect($entity['id'])->toStartWith('handle-')
        ->and($entity['id'])->not->toContain('demo-entity-a')
        ->and($entity)->not->toHaveKey('fingerprint');

    $attributes = $this->getJson('/client/network-explorer/entities/'.$entity['id'].'/attributes');

    $attributes->assertOk()
        ->assertJsonPath('redact_identifiers', true);

    expect($attributes->json('entity.id'))->toStartWith('handle-')
        ->and($attributes->json('attributes.0'))->toStartWith('redacted-');

    $this->getJson('/client/network-explorer/clusters/demo-cluster-1')->assertNotFound();
    $this->getJson('/client/network-explorer/entities/demo-entity-a/attributes')->assertNotFound();

    $networkId = $overview->json('referral.networks.0.id');

    expect($networkId)->toBeString()
        ->and($networkId)->toStartWith('handle-');

    $network = $this->getJson('/client/network-explorer/networks/'.$networkId);

    $network->assertOk();

    expect($network->json('summary.id'))->toStartWith('handle-');

    $this->getJson('/client/network-explorer/networks/demo-network-1')->assertNotFound();

    expect($network->json('nodes.0.id'))->toStartWith('redacted-');

    $modelSearch = $this->getJson('/client/network-explorer/search?q=Pixel');

    $modelSearch->assertOk();
    expect($modelSearch->json('results.0.id'))->toStartWith('handle-')
        ->and($modelSearch->json('results.0.label'))->toBe('Entity');

    $this->getJson('/client/network-explorer/search?q=demo-user-1')->assertJsonCount(0, 'results');
    $this->getJson('/client/network-explorer/search?q=demo-entity-a')->assertJsonCount(0, 'results');
    $this->getJson('/client/network-explorer/search?q=demo-network')->assertJsonCount(0, 'results');
});

it('returns 404 for unknown graphs', function (): void {
    $this->getJson('/admin/network-explorer/networks/missing')->assertNotFound();
    $this->getJson('/admin/network-explorer/entities/missing/attributes')->assertNotFound();
});

it('requires authentication', function (): void {
    auth()->logout();

    $response = $this->getJson('/admin/network-explorer/overview');

    expect($response->status())->toBeIn([302, 401]);
});

it('serves ETag and answers conditional requests with 304', function (): void {
    $response = $this->getJson('/admin/network-explorer/overview');

    $response->assertOk();
    $etag = $response->headers->get('ETag');

    expect($etag)->toBeString()->not->toBe('')
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=120');

    $client = $this->getJson('/client/network-explorer/overview');

    expect($client->headers->get('Cache-Control'))->toContain('max-age=300');

    $this->withHeaders(['If-None-Match' => $etag])
        ->getJson('/admin/network-explorer/overview')
        ->assertStatus(304);
});

it('enforces the optional authorization gate', function (): void {
    config()->set('network-explorer.authorization.ability', 'network-explorer.view');

    Gate::define('network-explorer.view', fn (User $user): bool => false);

    $this->getJson('/admin/network-explorer/overview')->assertForbidden();

    Gate::define('network-explorer.view', fn (User $user): bool => true);

    $this->getJson('/admin/network-explorer/overview')->assertOk();
});

it('passes endpoint urls, thresholds and the redaction flag to the renderer', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $admin = (new EntityRelationshipMapWidget)->getRendererConfiguration();

    expect($admin['kind'])->toBe('entity-map')
        ->and($admin['mode'])->toBe('admin')
        ->and($admin['redact_identifiers'])->toBeFalse()
        ->and($admin['thresholds'])->toBe([
            'shared_attributes' => 2,
            'critical' => 100,
            'warning' => 40,
        ])
        ->and($admin['endpoints']['overview'])->toContain('/admin/network-explorer/overview')
        ->and($admin['endpoints']['cluster'])->toContain('__CLUSTER__')
        ->and($admin['endpoints']['network'])->toContain('__NETWORK__')
        ->and($admin['endpoints']['entity_attributes'])->toContain('__ENTITY__');

    Filament::setCurrentPanel(Filament::getPanel('client'));

    $client = (new ReferralNetworkExplorerWidget)->getRendererConfiguration();

    expect($client['kind'])->toBe('referral-explorer')
        ->and($client['mode'])->toBe('client')
        ->and($client['redact_identifiers'])->toBeTrue()
        ->and($client['endpoints']['overview'])->toContain('/client/network-explorer/overview');
});

it('renders the explorer pages through the js widget', function (): void {
    $entityMap = $this->get('/admin/entity-relationship-map');

    $entityMap->assertOk();
    expect($entityMap->getContent())->toContain('jsWidgetComponent');

    $referral = $this->get('/admin/referral-network-explorer');

    $referral->assertOk();
    expect($referral->getContent())->toContain('jsWidgetComponent');

    $client = $this->get('/client/entity-relationship-map');

    $client->assertOk();
    expect($client->getContent())->toContain('jsWidgetComponent');
});

final class RecordingGraphCache implements GraphCache
{
    /** @var list<string> */
    public array $keys = [];

    public function get(GraphCacheKey $key): ?GraphPayload
    {
        $this->keys[] = $key->toString();

        return null;
    }

    public function put(GraphCacheKey $key, GraphPayload $payload, DateTimeInterface|int|null $ttl = null): void
    {
        $this->keys[] = $key->toString();
    }

    public function forget(GraphCacheKey $key): void
    {
        $this->keys[] = $key->toString();
    }

    public function forgetGraph(string $graph): void
    {
        $this->keys[] = 'forget-graph:'.$graph;
    }

    public function supportsTags(): bool
    {
        return false;
    }
}

it('keys the payload cache by panel and mode', function (): void {
    $cache = new RecordingGraphCache;
    $this->app->instance(GraphCache::class, $cache);

    $this->getJson('/admin/network-explorer/overview')->assertOk();
    $this->getJson('/client/network-explorer/overview')->assertOk();

    expect($cache->keys)->toContain(
        ...array_filter($cache->keys, fn (string $key): bool => str_starts_with($key, 'admin:none:overview:overview:')),
    )->and($cache->keys)->toContain(
        ...array_filter($cache->keys, fn (string $key): bool => str_starts_with($key, 'client:none:overview:overview:')),
    );
});
