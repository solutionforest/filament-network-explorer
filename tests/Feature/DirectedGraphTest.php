<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\Sources\DirectedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;

uses(RefreshDatabase::class);

function seedFollowEdges(): void
{
    $recent = now()->subDay()->toDateTimeString();
    $old = now()->subMonth()->toDateTimeString();

    $edges = [
        // A mutual triangle: a complete follow ring.
        ['1', '2', $old], ['2', '1', $old],
        ['2', '3', $old], ['3', '2', $old],
        ['1', '3', $old], ['3', '1', $old],
        // A spam-like account follows three people who never follow back.
        ['4', '1', $old], ['4', '2', $old], ['4', '3', $old],
        // A celebrity followed by everyone; five of the follows are recent.
        ['1', '5', $recent], ['2', '5', $recent], ['3', '5', $recent],
        ['4', '5', $recent], ['6', '5', $recent], ['7', '5', $old],
        // A mutual pair, plus an account that follows outward.
        ['6', '7', $old], ['7', '6', $old],
        ['8', '6', $old], ['8', '9', $old],
        // Separate communities.
        ['10', '11', $old], ['11', '10', $old],
        ['12', '13', $recent],
    ];

    foreach ($edges as [$follower, $followee, $at]) {
        DB::table('follows')->insert([
            'follower_id' => $follower,
            'followee_id' => $followee,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }
}

function rebuildFollows(bool $full = true): void
{
    $exit = Artisan::call('network-graph:rebuild', [
        'graphs' => ['follows'],
        '--sync' => true,
        '--full' => $full,
    ]);

    expect($exit)->toBe(0);
}

beforeEach(function (): void {
    Schema::create('follows', function (Blueprint $table): void {
        $table->id();
        $table->string('follower_id', 191);
        $table->string('followee_id', 191);
        $table->timestamps();
    });

    config()->set('network-explorer.follow_graph', 'follows');
    config()->set('network-explorer.follow.insights.spam_min_following', 3);
    config()->set('network-explorer.follow.insights.max_ring_size', 5);
    config()->set('network-explorer.follow.community_members', 6);

    NetworkGraph::directed('follows')
        ->pivot('follows', from: 'follower_id', to: 'followee_id')
        ->occurredKey('created_at');

    seedFollowEdges();
});

it('resolves a directed graph without registering a source', function (): void {
    expect(NetworkGraph::source('follows'))->toBeInstanceOf(DirectedGraphSource::class)
        ->and(NetworkGraph::followSource())->toBeInstanceOf(DirectedGraphSource::class);
});

it('computes in-degree, out-degree and mutual follows in batch', function (): void {
    rebuildFollows();

    $one = DB::table('network_graph_directed_nodes')->where('node_id', '1')->first();
    $four = DB::table('network_graph_directed_nodes')->where('node_id', '4')->first();
    $five = DB::table('network_graph_directed_nodes')->where('node_id', '5')->first();

    expect((int) $one->in_degree)->toBe(3)
        ->and((int) $one->out_degree)->toBe(3)
        ->and((int) $one->mutual_count)->toBe(2)
        ->and((int) $four->out_degree)->toBe(4)
        ->and((int) $four->mutual_count)->toBe(0)
        ->and((int) $five->in_degree)->toBe(6)
        ->and((int) $five->out_degree)->toBe(0)
        ->and(DB::table('network_graph_edges')->where('mutual', true)->whereColumn('from_id', '<', 'to_id')->count())->toBe(5);
});

it('assigns connected communities', function (): void {
    rebuildFollows();

    $one = DB::table('network_graph_directed_nodes')->where('node_id', '1')->first();
    $nine = DB::table('network_graph_directed_nodes')->where('node_id', '9')->first();
    $ten = DB::table('network_graph_directed_nodes')->where('node_id', '10')->first();

    expect($one->community_id)->toBe('1')
        ->and($nine->community_id)->toBe('1')
        ->and($ten->community_id)->toBe('10');

    $big = DB::table('network_graph_communities')->where('community_id', '1')->first();
    $pair = DB::table('network_graph_communities')->where('community_id', '10')->first();

    expect((int) $big->size)->toBe(9)
        ->and((int) $big->mutual_edge_count)->toBe(4)
        ->and((int) $pair->size)->toBe(2)
        ->and((int) $pair->mutual_edge_count)->toBe(1);
});

it('computes the following insights', function (): void {
    rebuildFollows();

    $source = NetworkGraph::followSource();
    $insights = $source->insights();

    expect($insights->mostFollowed[0])->toBe(['id' => '5', 'count' => 6])
        ->and($insights->fastestGrowing[0])->toBe(['id' => '5', 'gained' => 5])
        ->and($insights->spamLike[0]['id'])->toBe('4')
        ->and($insights->spamLike[0]['following'])->toBe(4)
        ->and($insights->spamLike[0]['mutual'])->toBe(0)
        ->and($insights->spamLike[0]['follow_back_rate'])->toBe(0.0)
        ->and($insights->followRings[0])->toBe(['size' => 3, 'members' => ['1', '2', '3']])
        ->and($insights->totalNodes)->toBe(13)
        ->and($insights->totalEdges)->toBe(22)
        ->and($insights->mutualEdges)->toBe(5)
        ->and($insights->totalCommunities)->toBe(3);
});

it('returns communities with bounded top members', function (): void {
    rebuildFollows();

    $communities = NetworkGraph::followSource()->communities(new GraphScope(limit: 2));

    expect($communities)->toHaveCount(2)
        ->and($communities[0]->id)->toBe('1')
        ->and($communities[0]->size)->toBe(9)
        ->and(count($communities[0]->members))->toBe(6)
        ->and($communities[0]->members[0]->id)->toBe('5');
});

it('returns a bounded ego network with omitted counts', function (): void {
    config()->set('network-explorer.follow.ego.fanout', 2);
    rebuildFollows();

    $source = NetworkGraph::followSource();
    $ego = $source->ego('5', 2, new GraphScope(limit: 100));

    expect($ego)->not->toBeNull()
        ->and($ego?->rootId)->toBe('5')
        ->and($ego?->hops)->toBe(2)
        ->and($ego?->truncated)->toBeTrue();

    $root = null;

    foreach ($ego?->nodes ?? [] as $node) {
        if ($node->id === '5') {
            $root = $node;
        }
    }

    expect($root)->not->toBeNull()
        ->and($root?->moreIn)->toBe(4)
        ->and($root?->moreOut)->toBe(0);

    $capped = $source->ego('5', 2, new GraphScope(limit: 3));

    expect($capped)->not->toBeNull()
        ->and(count($capped?->nodes ?? []))->toBeLessThanOrEqual(3)
        ->and($capped?->truncated)->toBeTrue();

    expect($source->ego('missing', 2, new GraphScope))->toBeNull();
});

it('shows high-degree hubs without expanding them', function (): void {
    config()->set('network-explorer.follow.ego.expand_max_degree', 1);
    rebuildFollows();

    $source = NetworkGraph::followSource();
    $ego = $source->ego('5', 2, new GraphScope(limit: 100));

    expect($ego)->not->toBeNull()
        ->and(count($ego?->nodes ?? []))->toBe(7)
        ->and($ego?->truncated)->toBeTrue();
});

it('serves the following overview and ego endpoints', function (): void {
    $this->actingAs(new User);

    config()->set('network-explorer.follow.ego.fanout', 50);
    rebuildFollows();

    config()->set('network-explorer.views.follow_explorer', true);

    $overview = $this->getJson('/admin/network-explorer/follows/overview');

    $overview->assertOk()
        ->assertJsonPath('mode', 'admin')
        ->assertJsonPath('follow.insights.most_followed.0.id', '5')
        ->assertJsonPath('follow.insights.most_followed.0.count', 6)
        ->assertJsonPath('follow.insights.follow_rings.0.size', 3)
        ->assertJsonPath('follow.totals.people', 13)
        ->assertJsonPath('follow.totals.communities', 3)
        ->assertJsonStructure([
            'follow' => [
                'communities' => [['id', 'size', 'members']],
                'insights' => ['most_followed', 'fastest_growing', 'spam_like', 'follow_rings', 'totals'],
                'totals',
            ],
        ]);

    $ego = $this->getJson('/admin/network-explorer/follows/people/5/ego?hops=1');

    $ego->assertOk()
        ->assertJsonPath('ego.root', '5')
        ->assertJsonPath('ego.hops', 1)
        ->assertJsonCount(7, 'ego.nodes');

    expect($ego->json('ego.nodes.0.id'))->toBe('5')
        ->and($ego->json('ego.edges'))->toBeArray();

    $edgeCount = $ego->json('ego.edges');
    $edgeCount = is_array($edgeCount) ? count($edgeCount) : 0;

    expect($edgeCount)->toBeGreaterThanOrEqual(6);

    $this->getJson('/admin/network-explorer/follows/people/5/ego?hops=3')
        ->assertOk()
        ->assertJsonPath('ego.hops', 3);

    $this->getJson('/admin/network-explorer/follows/people/5/ego?hops=50')
        ->assertOk()
        ->assertJsonPath('ego.hops', 4);

    $this->getJson('/admin/network-explorer/follows/people/missing/ego')->assertNotFound();
});

it('redacts and resolves client identifiers on the following explorer', function (): void {
    config()->set('network-explorer.follow.ego.fanout', 50);
    rebuildFollows();

    $this->actingAs(new User);

    config()->set('network-explorer.views.follow_explorer', true);

    $overview = $this->getJson('/client/network-explorer/follows/overview');

    $overview->assertOk()
        ->assertJsonPath('mode', 'client')
        ->assertJsonPath('redact_identifiers', true);

    $person = $overview->json('follow.insights.most_followed.0.id');

    expect($person)->toBeString()
        ->and($person)->toStartWith('handle-')
        ->and($person)->not->toContain('"5"');

    $ego = $this->getJson('/client/network-explorer/follows/people/'.(string) $person.'/ego?hops=1');

    $ego->assertOk();

    expect($ego->json('ego.root'))->toBeString()
        ->and($ego->json('ego.root'))->toStartWith('handle-');

    $this->getJson('/client/network-explorer/follows/people/5/ego')->assertNotFound();
});
