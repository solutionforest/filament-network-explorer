<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use SolutionForest\FilamentNetworkExplorer\Contracts\DeviceGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\Coordinates;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralEdge;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNode;
use SolutionForest\FilamentNetworkExplorer\Database\Seeders\DemoGraphSeeder;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app(DemoGraphSeeder::class)->run();
});

it('serves the demo device graph through the generic source', function (): void {
    $source = app(DeviceGraphSource::class);
    $scope = new GraphScope;

    $clusters = $source->clusters($scope);

    expect($clusters)->toHaveCount(1)
        ->and($clusters[0]->id)->toBe('demo-cluster-1')
        ->and($clusters[0]->deviceCount)->toBe(2)
        ->and($clusters[0]->accountCount)->toBe(3)
        ->and($clusters[0]->severity)->toBe('warning');

    $cluster = $source->cluster('demo-cluster-1', $scope);

    expect($cluster)->not->toBeNull()
        ->and($cluster?->devices)->toHaveCount(2)
        ->and($cluster?->links)->toHaveCount(1)
        ->and($cluster?->links[0]->weight)->toBe(2)
        ->and($cluster?->center)->toBeInstanceOf(Coordinates::class)
        ->and($cluster?->center?->x)->toBe(6.0)
        ->and($cluster?->center?->z)->toBe(2.0);

    expect($source->accounts('demo-device-a', $scope))->toBe(['1001', '1002', '1003'])
        ->and($source->accounts('unknown-device', $scope))->toBe([])
        ->and($source->revision())->toHaveLength(32);
});

it('serves the demo referral graph through the generic source', function (): void {
    $source = app(ReferralGraphSource::class);
    $scope = new GraphScope;

    $networks = $source->networks($scope);

    expect($networks)->toHaveCount(1)
        ->and($networks[0]->id)->toBe('demo-network-1')
        ->and($networks[0]->size)->toBe(4)
        ->and($networks[0]->rootIds)->toBe(['demo-user-1'])
        ->and($networks[0]->maxDepth)->toBe(2)
        ->and($networks[0]->maxDirectReferrals)->toBe(2)
        ->and($networks[0]->maxDownstreamReach)->toBe(3);

    $network = $source->network('demo-network-1', $scope);

    expect($network)->not->toBeNull()
        ->and($network?->nodes)->toHaveCount(4)
        ->and($network?->edges)->toHaveCount(3);

    $nodes = collect($network?->nodes)->keyBy(fn (ReferralNode $node): string => $node->id);

    expect($nodes->get('demo-user-1')?->depth)->toBeNull()
        ->and($nodes->get('demo-user-1')?->directReferrals)->toBe(2)
        ->and($nodes->get('demo-user-1')?->downstreamReach)->toBe(3)
        ->and($nodes->get('demo-user-2')?->depth)->toBe(1)
        ->and($nodes->get('demo-user-2')?->directReferrals)->toBe(1)
        ->and($nodes->get('demo-user-2')?->downstreamReach)->toBe(1)
        ->and($nodes->get('demo-user-3')?->depth)->toBe(2)
        ->and($nodes->get('demo-user-4')?->depth)->toBe(1);

    $pairs = collect($network?->edges)
        ->map(fn (ReferralEdge $edge): string => $edge->referrerId.'>'.$edge->inviteeId)
        ->all();

    expect($pairs)->toBe([
        'demo-user-1>demo-user-2',
        'demo-user-1>demo-user-4',
        'demo-user-2>demo-user-3',
    ]);
});

it('returns referral leaderboards from the closure table', function (): void {
    $leaderboards = app(ReferralGraphSource::class)->leaderboards(10);

    expect($leaderboards['direct'][0])->toBe(['id' => 'demo-user-1', 'count' => 2])
        ->and($leaderboards['direct'][1])->toBe(['id' => 'demo-user-2', 'count' => 1])
        ->and($leaderboards['downstream'][0])->toBe(['id' => 'demo-user-1', 'count' => 3])
        ->and($leaderboards['downstream'][1])->toBe(['id' => 'demo-user-2', 'count' => 1]);
});

it('honours scope limits and search through the generic sources', function (): void {
    $devices = app(DeviceGraphSource::class);
    $referrals = app(ReferralGraphSource::class);

    expect($devices->clusters(new GraphScope(limit: 1, offset: 1)))->toBe([])
        ->and($referrals->networks(new GraphScope(search: 'no-such-network')))->toBe([])
        ->and($referrals->networks(new GraphScope(search: 'demo-network')))->toHaveCount(1);
});
