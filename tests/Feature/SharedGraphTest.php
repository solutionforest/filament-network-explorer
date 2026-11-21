<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\Sources\PivotSharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelGraphSource;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;

uses(RefreshDatabase::class);

function seedMatchPlayers(): void
{
    $matches = [
        // A regular four-player squad that keeps playing together.
        'squad-match-1' => ['1', '2', '3', '4'],
        'squad-match-2' => ['1', '2', '3', '4'],
        'squad-match-3' => ['1', '2', '3'],
        // Two accounts that only ever play with each other.
        'pair-match-1' => ['5', '6'],
        'pair-match-2' => ['5', '6'],
        'pair-match-3' => ['5', '6'],
        // Three players who met once; pruned by the minimum shared count.
        'once-match' => ['7', '8', '9'],
        // A large lobby; pair generation is capped per match.
        'lobby-match' => ['lobby-01', 'lobby-02', 'lobby-03', 'lobby-04', 'lobby-05', 'lobby-06', 'lobby-07', 'lobby-08', 'lobby-09', 'lobby-10'],
    ];

    foreach ($matches as $match => $players) {
        foreach ($players as $player) {
            DB::table('match_players')->insert([
                'match_id' => $match,
                'user_id' => $player,
                'created_at' => now()->subDays(3)->toDateTimeString(),
                'updated_at' => now()->subDays(3)->toDateTimeString(),
            ]);
        }
    }
}

function seedUserDevices(): void
{
    foreach (['1', '2', '3'] as $user) {
        DB::table('user_devices')->insert([
            'user_id' => $user,
            'device_id' => 'device-shared',
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);
    }

    DB::table('user_devices')->insert([
        'user_id' => '5',
        'device_id' => 'device-solo',
        'created_at' => now()->toDateTimeString(),
        'updated_at' => now()->toDateTimeString(),
    ]);

    DB::table('user_devices')->insert([
        'user_id' => '6',
        'device_id' => 'device-solo',
        'created_at' => now()->toDateTimeString(),
        'updated_at' => now()->toDateTimeString(),
    ]);
}

function rebuildShared(array $graphs = ['co-play']): void
{
    $exit = Artisan::call('network-graph:rebuild', [
        'graphs' => $graphs,
        '--sync' => true,
        '--full' => true,
    ]);

    expect($exit)->toBe(0);
}

beforeEach(function (): void {
    Schema::create('match_players', function (Blueprint $table): void {
        $table->id();
        $table->string('match_id', 191);
        $table->string('user_id', 191);
        $table->timestamps();
    });

    Schema::create('user_devices', function (Blueprint $table): void {
        $table->id();
        $table->string('user_id', 191);
        $table->string('device_id', 191);
        $table->timestamps();
    });

    config()->set('network-explorer.shared_graph', 'co-play');
    config()->set('network-explorer.shared.max_group_size', 200);
    config()->set('network-explorer.shared.insights.min_squad_size', 3);
    config()->set('network-explorer.shared.insights.max_squad_size', 8);

    NetworkGraph::shared('co-play')
        ->pivot('match_players', node: 'user_id', via: 'match_id')
        ->minShared(2)
        ->occurredKey('created_at')
        ->overlapGraph('shared-devices');

    NetworkGraph::shared('shared-devices')
        ->pivot('user_devices', node: 'user_id', via: 'device_id')
        ->minShared(1);

    seedMatchPlayers();
    seedUserDevices();
});

it('resolves a pivot-backed shared graph without registering a source', function (): void {
    expect(NetworkGraph::source('co-play'))->toBeInstanceOf(PivotSharedGraphSource::class)
        ->and(NetworkGraph::sharedSource())->toBeInstanceOf(PivotSharedGraphSource::class);
});

it('computes weighted pairs, prunes below the minimum and counts partners', function (): void {
    rebuildShared();

    expect(DB::table('network_graph_pairs')->where('graph', 'co-play')->count())->toBe(7)
        ->and((int) DB::table('network_graph_pairs')->where('node_a', '1')->where('node_b', '2')->value('weight'))->toBe(3)
        ->and((int) DB::table('network_graph_pairs')->where('node_a', '1')->where('node_b', '4')->value('weight'))->toBe(2)
        ->and(DB::table('network_graph_pairs')->where('node_a', '7')->exists())->toBeFalse()
        ->and(DB::table('network_graph_pairs')->where('node_a', 'lobby-01')->exists())->toBeFalse();

    $one = DB::table('network_graph_shared_nodes')->where('graph', 'co-play')->where('node_id', '1')->first();
    $five = DB::table('network_graph_shared_nodes')->where('graph', 'co-play')->where('node_id', '5')->first();

    expect($one)->not->toBeNull()
        ->and((int) $one->shared_count)->toBe(3)
        ->and((int) $one->partner_count)->toBe(3)
        ->and((int) $one->repeat_partner_count)->toBe(3)
        ->and((int) $five->partner_count)->toBe(1)
        ->and((int) $five->repeat_partner_count)->toBe(1);
});

it('bounds pair generation for a large shared group', function (): void {
    config()->set('network-explorer.shared.max_group_size', 3);
    config()->set('network-explorer.shared.insights.min_squad_size', 3);
    config()->set('network-explorer.shared.insights.max_squad_size', 3);

    NetworkGraph::shared('co-play')
        ->pivot('match_players', node: 'user_id', via: 'match_id')
        ->minShared(1);

    rebuildShared();

    $lobbyPairs = DB::table('network_graph_pairs')
        ->where('graph', 'co-play')
        ->where('node_a', 'like', 'lobby-%')
        ->count();

    // Only the first three lobby ids were paired: 3 choose 2 = 3 pairs.
    expect($lobbyPairs)->toBe(3);
});

it('assigns connected groups and computes the shared insights', function (): void {
    rebuildShared(['shared-devices']);
    rebuildShared(['co-play']);

    $groups = NetworkGraph::sharedSource()->groups(new GraphScope(limit: 10));

    expect($groups[0]->id)->toBe('1')
        ->and($groups[0]->size)->toBe(4)
        ->and($groups[0]->edgeCount)->toBe(6)
        ->and($groups[0]->density())->toBe(1.0);

    $insights = NetworkGraph::sharedSource()->insights();

    expect($insights->regularSquads[0]['id'])->toBe('1')
        ->and($insights->regularSquads[0]['size'])->toBe(4)
        ->and($insights->regularSquads[0]['members'])->toBe(['1', '2', '3', '4'])
        ->and($insights->suspiciousPairs[0])->toBe([
            'a' => '5',
            'b' => '6',
            'weight' => 3,
            'partners_a' => 1,
            'partners_b' => 1,
        ])
        ->and($insights->soloAccounts[0]['id'])->toBe('5')
        ->and($insights->soloAccounts[0]['partner'])->toBe('6')
        ->and($insights->deviceOverlap)->not->toBeNull()
        ->and($insights->deviceOverlap['count'] ?? 0)->toBe(5)
        ->and($insights->totalNodes)->toBe(19)
        ->and($insights->totalPairs)->toBe(7)
        ->and($insights->totalGroups)->toBe(2);
});

it('serves the shared overview and group endpoints', function (): void {
    $this->actingAs(new User);

    rebuildShared();

    config()->set('network-explorer.views.shared_explorer', true);

    $overview = $this->getJson('/admin/network-explorer/shared/overview');

    $overview->assertOk()
        ->assertJsonPath('mode', 'admin')
        ->assertJsonPath('shared.totals.nodes', 19)
        ->assertJsonPath('shared.totals.pairs', 7)
        ->assertJsonPath('shared.insights.regular_squads.0.id', '1')
        ->assertJsonPath('shared.insights.suspicious_pairs.0.a', '5')
        ->assertJsonStructure([
            'shared' => [
                'groups' => [['id', 'size', 'edges', 'members']],
                'insights' => ['regular_squads', 'suspicious_pairs', 'solo_accounts', 'totals'],
                'totals',
            ],
        ]);

    $group = $this->getJson('/admin/network-explorer/shared/groups/1');

    $group->assertOk()
        ->assertJsonPath('group.id', '1')
        ->assertJsonPath('group.size', 4)
        ->assertJsonCount(4, 'group.nodes')
        ->assertJsonCount(6, 'group.edges');

    $this->getJson('/admin/network-explorer/shared/groups/missing')->assertNotFound();
});

it('redacts and resolves client identifiers on the shared explorer', function (): void {
    $this->actingAs(new User);

    rebuildShared();

    config()->set('network-explorer.views.shared_explorer', true);

    $overview = $this->getJson('/client/network-explorer/shared/overview');

    $overview->assertOk()
        ->assertJsonPath('mode', 'client')
        ->assertJsonPath('redact_identifiers', true);

    $groupId = $overview->json('shared.groups.0.id');
    $nodeId = $overview->json('shared.groups.0.members.0.id');

    expect($groupId)->toBeString()->toStartWith('handle-')
        ->and($nodeId)->toBeString()->toStartWith('redacted-');

    $group = $this->getJson('/client/network-explorer/shared/groups/'.(string) $groupId);

    $group->assertOk();

    expect($group->json('group.id'))->toBeString()->toStartWith('handle-');

    $this->getJson('/client/network-explorer/shared/groups/1')->assertNotFound();
});

it('serves the existing entity map through the shared contract', function (): void {
    expect(NetworkGraph::sharedSource('shared-attributes'))->toBeInstanceOf(ReadModelGraphSource::class);

    $groups = NetworkGraph::sharedSource('shared-attributes')->groups(new GraphScope(limit: 10));

    expect($groups)->toBeArray();
});
