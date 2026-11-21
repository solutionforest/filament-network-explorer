<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphInsightSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookService;
use SolutionForest\FilamentNetworkExplorer\Sources\DirectDirectedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\DirectSharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\DirectTreeGraphSource;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\ReferralMember;

uses(RefreshDatabase::class);

function seedDirectTreeMembers(): void
{
    $rows = [
        ['id' => 1, 'referred_by_id' => null],
        ['id' => 2, 'referred_by_id' => 1],
        ['id' => 3, 'referred_by_id' => 1],
        ['id' => 4, 'referred_by_id' => 2],
        ['id' => 5, 'referred_by_id' => 3],
        ['id' => 6, 'referred_by_id' => 4],
        ['id' => 20, 'referred_by_id' => null],
        ['id' => 21, 'referred_by_id' => 20],
        ['id' => 30, 'referred_by_id' => 30],
        ['id' => 40, 'referred_by_id' => 41],
        ['id' => 41, 'referred_by_id' => 40],
        ['id' => 42, 'referred_by_id' => 40],
        ['id' => 50, 'referred_by_id' => 999],
    ];

    foreach ($rows as $row) {
        DB::table('referral_members')->insert([...$row, 'created_at' => now(), 'updated_at' => now()]);
    }
}

function seedDirectFollowRows(): void
{
    $edges = [
        ['1', '2'], ['2', '1'], ['2', '3'], ['3', '1'],
        ['1', '5'], ['2', '5'], ['3', '5'],
        ['6', '7'], ['7', '6'],
        ['10', '11'], ['11', '10'],
    ];

    foreach ($edges as [$from, $to]) {
        DB::table('direct_follows')->insert([
            'follower_id' => $from,
            'followee_id' => $to,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

function seedDirectMatches(): void
{
    $matches = [
        'squad-1' => ['1', '2', '3', '4'],
        'squad-2' => ['1', '2', '3', '4'],
        'squad-3' => ['1', '2', '3'],
        'pair-1' => ['5', '6'],
        'pair-2' => ['5', '6'],
        'pair-3' => ['5', '6'],
        'once' => ['7', '8', '9'],
    ];

    foreach ($matches as $match => $players) {
        foreach ($players as $player) {
            DB::table('direct_match_players')->insert([
                'match_id' => $match,
                'user_id' => $player,
                'created_at' => now()->subDays(3)->toDateTimeString(),
                'updated_at' => now()->subDays(3)->toDateTimeString(),
            ]);
        }
    }
}

beforeEach(function (): void {
    Schema::create('referral_members', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->nullable();
        $table->unsignedBigInteger('referred_by_id')->nullable();
        $table->timestamps();
    });

    Schema::create('direct_follows', function (Blueprint $table): void {
        $table->id();
        $table->string('follower_id', 191);
        $table->string('followee_id', 191);
        $table->timestamps();
    });

    Schema::create('direct_match_players', function (Blueprint $table): void {
        $table->id();
        $table->string('match_id', 191);
        $table->string('user_id', 191);
        $table->timestamps();
    });

    config()->set('network-explorer.referral_graph', 'direct-referrals');
    config()->set('network-explorer.follow_graph', 'direct-follows');
    config()->set('network-explorer.shared_graph', 'direct-co-play');

    NetworkGraph::tree('direct-referrals')
        ->model(ReferralMember::class)
        ->parentKey('referred_by_id')
        ->direct();

    NetworkGraph::directed('direct-follows')
        ->pivot('direct_follows', from: 'follower_id', to: 'followee_id')
        ->direct();

    NetworkGraph::shared('direct-co-play')
        ->pivot('direct_match_players', node: 'user_id', via: 'match_id')
        ->minShared(2)
        ->direct();
});

it('resolves every graph kind to a bundled direct source', function (): void {
    expect(NetworkGraph::source('direct-referrals'))->toBeInstanceOf(DirectTreeGraphSource::class)
        ->and(NetworkGraph::referralSource())->toBeInstanceOf(DirectTreeGraphSource::class)
        ->and(NetworkGraph::source('direct-follows'))->toBeInstanceOf(DirectDirectedGraphSource::class)
        ->and(NetworkGraph::followSource())->toBeInstanceOf(DirectDirectedGraphSource::class)
        ->and(NetworkGraph::source('direct-co-play'))->toBeInstanceOf(DirectSharedGraphSource::class)
        ->and(NetworkGraph::sharedSource())->toBeInstanceOf(DirectSharedGraphSource::class);
});

it('warms no read-model tables and skips insights in direct mode', function (): void {
    seedDirectTreeMembers();

    $source = NetworkGraph::referralSource();

    expect($source)->not->toBeInstanceOf(GraphInsightSource::class);

    Artisan::call('network-graph:rebuild', [
        'graphs' => ['direct-referrals'],
        '--sync' => true,
        '--full' => true,
    ]);

    expect(DB::table('network_graph_nodes')->count())->toBe(0)
        ->and(DB::table('network_graph_networks')->count())->toBe(0);
});

it('derives tree networks, depth and downstream reach live', function (): void {
    seedDirectTreeMembers();

    $source = NetworkGraph::referralSource();
    $networks = $source->networks(new GraphScope(limit: 100));
    $byId = [];

    foreach ($networks as $network) {
        $byId[$network->id] = $network;
    }

    expect($networks)->toHaveCount(5)
        ->and($byId['1']->size)->toBe(6)
        ->and($byId['1']->maxDepth)->toBe(3)
        ->and($byId['1']->maxDirectReferrals)->toBe(2)
        ->and($byId['1']->maxDownstreamReach)->toBe(5)
        ->and($byId['1']->rootIds)->toBe(['1'])
        ->and($byId['20']->size)->toBe(2)
        ->and($byId['30']->selfReferralCount)->toBe(1)
        ->and($byId['40']->cycleCount)->toBe(2)
        ->and($byId['50']->size)->toBe(1);

    $network = $source->network('1', new GraphScope(limit: 100, offset: 0));
    $nodes = [];

    foreach ($network?->nodes ?? [] as $node) {
        $nodes[$node->id] = $node;
    }

    expect($network)->not->toBeNull()
        ->and($network?->edges)->toHaveCount(5)
        ->and($nodes['1']->depth)->toBe(0)
        ->and($nodes['1']->directReferrals)->toBe(2)
        ->and($nodes['1']->downstreamReach)->toBe(5)
        ->and($nodes['6']->depth)->toBe(3)
        ->and($nodes['6']->downstreamReach)->toBe(0);

    $mutual = $source->network('40', new GraphScope(limit: 100));
    $cycleNodes = [];

    foreach ($mutual?->nodes ?? [] as $node) {
        $cycleNodes[$node->id] = $node;
    }

    expect($mutual?->summary->cycleCount)->toBe(2)
        ->and($cycleNodes['40']->inCycle)->toBe(true)
        ->and($cycleNodes['42']->depth)->toBe(1);
});

it('computes the direct leaderboard live and omits downstream reach', function (): void {
    seedDirectTreeMembers();

    $leaderboards = NetworkGraph::referralSource()->leaderboards(10);

    expect($leaderboards['direct'][0])->toBe(['id' => '1', 'count' => 2])
        ->and($leaderboards['direct'][1])->toBe(['id' => '40', 'count' => 2])
        ->and($leaderboards['downstream'])->toBe([]);
});

it('serves an empty tree overview when the node cap is exceeded', function (): void {
    config()->set('network-explorer.direct.max_nodes', 3);
    seedDirectTreeMembers();

    expect(NetworkGraph::referralSource()->networks(new GraphScope))->toBe([])
        ->and(NetworkGraph::referralSource()->network('1', new GraphScope))->toBeNull();
});

it('bumps the live tree revision when the host table changes', function (): void {
    seedDirectTreeMembers();

    $manager = NetworkGraph::getFacadeRoot();
    $before = $manager->revision('direct-referrals');

    DB::table('referral_members')->insert([
        'id' => 60,
        'referred_by_id' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect($manager->revision('direct-referrals'))->not->toBe($before);
});

it('derives directed communities and degrees live', function (): void {
    seedDirectFollowRows();

    $communities = NetworkGraph::followSource()->communities(new GraphScope(limit: 100));

    expect($communities)->toHaveCount(3)
        ->and($communities[0]->id)->toBe('1')
        ->and($communities[0]->size)->toBe(4)
        ->and($communities[0]->edgeCount)->toBe(7)
        ->and($communities[0]->mutualEdgeCount)->toBe(1)
        ->and($communities[0]->maxInDegree)->toBe(3)
        ->and($communities[0]->members[0]->id)->toBe('5');
});

it('expands a bounded directed ego network live', function (): void {
    seedDirectFollowRows();

    $ego = NetworkGraph::followSource()->ego('5', 2, new GraphScope(limit: 100));
    $nodes = [];

    foreach ($ego?->nodes ?? [] as $node) {
        $nodes[$node->id] = $node;
    }

    expect($ego)->not->toBeNull()
        ->and($ego?->nodes)->toHaveCount(4)
        ->and($ego?->edges)->toHaveCount(7)
        ->and($nodes['5']->hop)->toBe(0)
        ->and($nodes['5']->inDegree)->toBe(3)
        ->and($nodes['1']->hop)->toBe(1)
        ->and($nodes['1']->outDegree)->toBe(2)
        ->and($nodes['1']->mutualCount)->toBe(1)
        ->and(NetworkGraph::followSource()->ego('404', 2, new GraphScope))->toBeNull();
});

it('reports omitted followers when the ego fanout is smaller than the degree', function (): void {
    config()->set('network-explorer.follow.ego.fanout', 1);
    seedDirectFollowRows();

    $ego = NetworkGraph::followSource()->ego('5', 1, new GraphScope(limit: 100));
    $root = null;

    foreach ($ego?->nodes ?? [] as $node) {
        if ($node->id === '5') {
            $root = $node;
        }
    }

    expect($ego?->truncated)->toBe(true)
        ->and($root?->inDegree)->toBe(3)
        ->and($root?->moreIn)->toBe(2);
});

it('returns an empty following insight payload in direct mode', function (): void {
    seedDirectFollowRows();

    $insights = NetworkGraph::followSource()->insights();

    expect($insights->mostFollowed)->toBe([])
        ->and($insights->totalNodes)->toBe(0);
});

it('derives shared groups, weights and members live', function (): void {
    seedDirectMatches();

    $source = NetworkGraph::sharedSource();
    $groups = $source->groups(new GraphScope(limit: 100));

    expect($groups)->toHaveCount(2)
        ->and($groups[0]->id)->toBe('1')
        ->and($groups[0]->size)->toBe(4)
        ->and($groups[0]->edgeCount)->toBe(6)
        ->and($groups[0]->totalWeight)->toBe(15)
        ->and($groups[0]->maxWeight)->toBe(3)
        ->and($groups[0]->members[0]->id)->toBe('1')
        ->and($groups[1]->id)->toBe('5');

    $group = $source->group('1', new GraphScope(limit: 100));

    expect($group)->not->toBeNull()
        ->and($group?->members)->toHaveCount(4)
        ->and($group?->edges)->toHaveCount(6);

    expect($source->known(['1', '7', '404']))->toBe(['1', '7'])
        ->and($source->insights()->regularSquads)->toBe([]);
});

it('serves an empty shared overview when the pivot cap is exceeded', function (): void {
    config()->set('network-explorer.direct.max_edges', 2);
    seedDirectMatches();

    expect(NetworkGraph::sharedSource()->groups(new GraphScope))->toBe([])
        ->and(NetworkGraph::sharedSource()->group('1', new GraphScope))->toBeNull();
});

it('answers a tree quick look and its focus from the host table', function (): void {
    seedDirectTreeMembers();

    $look = NetworkGraph::quickLook('direct-referrals', '2', 10);

    expect($look)->not->toBeNull()
        ->and($look?->groupId)->toBe('1')
        ->and($look?->stats['Depth'])->toBe(1)
        ->and($look?->stats['Direct referrals'])->toBe(1)
        ->and($look?->stats['Total downstream'])->toBe(2)
        ->and($look?->relationsOfType('parent'))->toHaveCount(1)
        ->and(NetworkGraph::getFacadeRoot()->quickLook('direct-referrals', '404'))->toBeNull();

    $service = app(QuickLookService::class);

    expect($service->focusId('direct-referrals', '6'))->toBe('1')
        ->and($service->focusId('direct-referrals', '404'))->toBeNull();
});

it('answers a directed quick look with mutual flags', function (): void {
    seedDirectFollowRows();

    $service = app(QuickLookService::class);
    $look = $service->look('direct-follows', '1', 10);

    expect($look)->not->toBeNull()
        ->and($look?->stats['Followers'])->toBe(2)
        ->and($look?->stats['Following'])->toBe(2)
        ->and($look?->stats['Mutual'])->toBe(1)
        ->and($look?->relationsOfType('follows'))->toHaveCount(2)
        ->and($look?->relationsOfType('follower'))->toHaveCount(2)
        ->and($service->focusId('direct-follows', '1'))->toBe('1');
});

it('answers a shared quick look and its group focus', function (): void {
    seedDirectMatches();

    $service = app(QuickLookService::class);
    $look = $service->look('direct-co-play', '1', 10);

    expect($look)->not->toBeNull()
        ->and($look?->groupId)->toBe('1')
        ->and($look?->stats['Partners'])->toBe(3)
        ->and($look?->stats['Things shared'])->toBe(3)
        ->and($look?->relationsOfType('partner'))->toHaveCount(3)
        ->and($service->focusId('direct-co-play', '5'))->toBe('5')
        ->and($service->focusId('direct-co-play', '404'))->toBeNull();
});

it('keeps the direct-mode configuration defaults', function (): void {
    expect(app(NetworkExplorerConfig::class)->directMaxNodes())->toBe(20000)
        ->and(app(NetworkExplorerConfig::class)->directMaxEdges())->toBe(100000);
});
