<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Events\GraphRebuilt;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\Http\Payload\GraphPayloadFactory;
use SolutionForest\FilamentNetworkExplorer\Sources\ModelTreeGraphSource;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\ReferralMember;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\ReferralUuidMember;

uses(RefreshDatabase::class);

function seedModelTreeMembers(): void
{
    $signup = Carbon::parse('2026-01-01 00:00:00');

    $rows = [
        ['id' => 1, 'referred_by_id' => null, 'created_at' => $signup],
        ['id' => 2, 'referred_by_id' => 1, 'created_at' => $signup->copy()->addDay()],
        ['id' => 3, 'referred_by_id' => 1, 'created_at' => $signup->copy()->addDay()->addHour()],
        ['id' => 4, 'referred_by_id' => 2, 'created_at' => $signup->copy()->addDays(2)],
        ['id' => 5, 'referred_by_id' => 3, 'created_at' => $signup->copy()->addDays(3)],
        ['id' => 6, 'referred_by_id' => 4, 'created_at' => $signup->copy()->addDays(4)],
        ['id' => 20, 'referred_by_id' => null, 'created_at' => $signup->copy()->addDays(5)],
        ['id' => 21, 'referred_by_id' => 20, 'created_at' => $signup->copy()->addDays(6)],
        ['id' => 30, 'referred_by_id' => 30, 'created_at' => $signup->copy()->addDays(7)],
        ['id' => 40, 'referred_by_id' => 41, 'created_at' => $signup->copy()->addDays(8)],
        ['id' => 41, 'referred_by_id' => 40, 'created_at' => $signup->copy()->addDays(9)],
        ['id' => 42, 'referred_by_id' => 40, 'created_at' => $signup->copy()->addDays(10)],
        ['id' => 50, 'referred_by_id' => 999, 'created_at' => $signup->copy()->addDays(11)],
    ];

    foreach ($rows as $row) {
        DB::table('referral_members')->insert([...$row, 'updated_at' => $row['created_at']]);
    }
}

beforeEach(function (): void {
    Schema::create('referral_members', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->nullable();
        $table->unsignedBigInteger('referred_by_id')->nullable();
        $table->timestamps();
    });

    config()->set('network-explorer.insights.burst_min_signups', 2);

    NetworkGraph::tree('referrals')
        ->model(ReferralMember::class)
        ->parentKey('referred_by_id');

    seedModelTreeMembers();
});

function rebuildModelTreeReferrals(bool $full = true): void
{
    $exit = Artisan::call('network-graph:rebuild', [
        'graphs' => ['referrals'],
        '--sync' => true,
        '--full' => $full,
    ]);

    expect($exit)->toBe(0);
}

it('bumps the revision and fires a rebuild event', function (): void {
    Event::fake([GraphRebuilt::class]);

    $manager = NetworkGraph::getFacadeRoot();
    $before = $manager->revision('referrals');

    rebuildModelTreeReferrals();

    expect($manager->revision('referrals'))->not->toBe($before);

    Event::assertDispatched(
        GraphRebuilt::class,
        static fn (GraphRebuilt $event): bool => $event->graph === 'referrals' && $event->kind === 'tree',
    );
});

it('resolves a model tree graph without registering a source', function (): void {
    expect(NetworkGraph::source('referrals'))->toBeInstanceOf(ModelTreeGraphSource::class);
});

it('computes depth, roots, direct counts and downstream reach', function (): void {
    rebuildModelTreeReferrals();

    $a = DB::table('network_graph_nodes')->where('node_id', '1')->first();
    $b = DB::table('network_graph_nodes')->where('node_id', '2')->first();
    $f = DB::table('network_graph_nodes')->where('node_id', '6')->first();

    expect($a)->not->toBeNull()
        ->and((int) $a->depth)->toBe(0)
        ->and($a->network_id)->toBe('1')
        ->and((int) $a->direct_count)->toBe(2)
        ->and((int) $a->downstream_count)->toBe(5)
        ->and((int) $b->depth)->toBe(1)
        ->and((int) $b->downstream_count)->toBe(2)
        ->and((int) $f->depth)->toBe(3)
        ->and($f->network_id)->toBe('1');

    $network = DB::table('network_graph_networks')->where('network_id', '1')->first();

    expect($network)->not->toBeNull()
        ->and((int) $network->size)->toBe(6)
        ->and((int) $network->max_depth)->toBe(3)
        ->and((int) $network->max_direct)->toBe(2)
        ->and((int) $network->max_downstream)->toBe(5)
        ->and($network->root_id)->toBe('1');
});

it('treats a missing parent as a root', function (): void {
    rebuildModelTreeReferrals();

    $orphan = DB::table('network_graph_nodes')->where('node_id', '50')->first();

    expect($orphan->network_id)->toBe('50')
        ->and((int) $orphan->depth)->toBe(0);
});

it('detects self-referrals and cycles', function (): void {
    rebuildModelTreeReferrals();

    $self = DB::table('network_graph_nodes')->where('node_id', '30')->first();
    $x = DB::table('network_graph_nodes')->where('node_id', '40')->first();
    $y = DB::table('network_graph_nodes')->where('node_id', '41')->first();
    $child = DB::table('network_graph_nodes')->where('node_id', '42')->first();

    expect((int) $self->self_referral)->toBe(1)
        ->and($self->network_id)->toBe('30')
        ->and((int) $x->in_cycle)->toBe(1)
        ->and((int) $y->in_cycle)->toBe(1)
        ->and((int) $child->in_cycle)->toBe(0)
        ->and($x->network_id)->toBe('40')
        ->and($child->network_id)->toBe('40')
        ->and((int) $child->depth)->toBe(1);

    $cycle = DB::table('network_graph_networks')->where('network_id', '40')->first();

    expect((int) $cycle->cycle_count)->toBe(2)
        ->and((int) $cycle->size)->toBe(3);
});

it('flags referral nodes that appear on a linked entity', function (): void {
    DB::table('entity_clusters')->insert([
        'id' => 'cluster-1',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('entity_links')->insert([
        'cluster_id' => 'cluster-1',
        'entity_a' => 'entity-a',
        'entity_b' => 'entity-b',
        'weight' => 2,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach (['entity-a', 'entity-b'] as $entity) {
        DB::table('entity_attribute_links')->insert([
            'entity_id' => $entity,
            'attribute_id' => '2',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    rebuildModelTreeReferrals();

    $node = DB::table('network_graph_nodes')->where('node_id', '2')->first();

    expect((int) $node->on_shared_entity)->toBe(1)
        ->and((int) DB::table('network_graph_nodes')->where('node_id', '3')->first()->on_shared_entity)->toBe(0);
});

it('stores cached referral insights and exposes them on the overview', function (): void {
    rebuildModelTreeReferrals();

    $insightRow = DB::table('network_graph_insights')->where('graph', 'referrals')->first();
    $source = NetworkGraph::referralSource();

    expect($insightRow)->not->toBeNull()
        ->and($source)->toBeInstanceOf(ModelTreeGraphSource::class);

    $insights = $source instanceof ModelTreeGraphSource ? $source->insights() : null;

    expect($insights)->not->toBeNull()
        ->and($insights?->topReferrers[0]['id'] ?? null)->toBe('1')
        ->and($insights?->topReferrers[0]['direct'] ?? null)->toBe(2)
        ->and($insights?->biggestNetworks[0]['id'] ?? null)->toBe('1')
        ->and($insights?->biggestNetworks[0]['size'] ?? null)->toBe(6)
        ->and($insights?->bursts[0]['id'] ?? null)->toBe('1')
        ->and($insights?->bursts[0]['count'] ?? null)->toBe(2)
        ->and($insights?->totalNodes)->toBe(13)
        ->and($insights?->selfReferrals)->toBe(1)
        ->and($insights?->sharedEntityNodes)->toBe(0)
        ->and($insights?->signupToReferral['count'] ?? null)->toBeGreaterThan(0);

    $payload = app(GraphPayloadFactory::class)->overview(new GraphScope, false);
    $referral = $payload->data['referral'] ?? [];
    $insightPayload = is_array($referral) ? ($referral['insights'] ?? null) : null;

    expect($insightPayload)->toBeArray()
        ->and($insightPayload['top_referrers'][0]['id'] ?? null)->toBe('1');
});

it('redacts personal insight ids in client mode', function (): void {
    rebuildModelTreeReferrals();

    $payload = app(GraphPayloadFactory::class)->overview(new GraphScope, true);
    $referral = $payload->data['referral'] ?? [];
    $insightPayload = is_array($referral) ? ($referral['insights'] ?? null) : null;

    expect($insightPayload)->toBeArray()
        ->and($insightPayload['top_referrers'][0]['id'] ?? null)->not->toBe('1')
        ->and($insightPayload['biggest_networks'][0]['id'] ?? null)->toStartWith('handle-')
        ->and($insightPayload['biggest_networks'][0]['root'] ?? null)->toStartWith('redacted-');
});

it('rebuilds only the networks touched since the previous run', function (): void {
    rebuildModelTreeReferrals();

    $untouchedBefore = DB::table('network_graph_networks')->where('network_id', '40')->first();

    DB::table('referral_members')->where('id', 2)->update([
        'referred_by_id' => 20,
        'updated_at' => Carbon::parse('2026-02-01 00:00:00'),
    ]);

    rebuildModelTreeReferrals(false);

    $b = DB::table('network_graph_nodes')->where('node_id', '2')->first();
    $d = DB::table('network_graph_nodes')->where('node_id', '4')->first();
    $f = DB::table('network_graph_nodes')->where('node_id', '6')->first();
    $a = DB::table('network_graph_nodes')->where('node_id', '1')->first();
    $g = DB::table('network_graph_networks')->where('network_id', '20')->first();
    $untouchedAfter = DB::table('network_graph_networks')->where('network_id', '40')->first();

    expect($b->network_id)->toBe('20')
        ->and($d->network_id)->toBe('20')
        ->and($f->network_id)->toBe('20')
        ->and((int) $d->depth)->toBe(2)
        ->and((int) $g->size)->toBe(5)
        ->and((int) $a->direct_count)->toBe(1)
        ->and((int) $a->downstream_count)->toBe(2)
        ->and($untouchedAfter->updated_at)->toBe($untouchedBefore->updated_at);
});

it('attaches a long cycle and the branches hanging off every member in few queries', function (): void {
    $at = Carbon::parse('2026-03-01 00:00:00');

    foreach (range(100, 109) as $id) {
        DB::table('referral_members')->insert(['id' => $id, 'referred_by_id' => $id === 109 ? 100 : $id + 1, 'created_at' => $at, 'updated_at' => $at]);
    }

    foreach ([[200, 105], [201, 200], [202, 101]] as [$id, $parent]) {
        DB::table('referral_members')->insert(['id' => $id, 'referred_by_id' => $parent, 'created_at' => $at, 'updated_at' => $at]);
    }

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    rebuildModelTreeReferrals();

    $nodes = DB::table('network_graph_nodes')->whereIn('node_id', ['100', '105', '109', '200', '201', '202'])->get()->keyBy('node_id');

    expect(DB::table('network_graph_nodes')->whereNull('network_id')->count())->toBe(0)
        ->and($nodes['105']->network_id)->toBe('100')
        ->and((int) $nodes['109']->in_cycle)->toBe(1)
        ->and((int) $nodes['200']->depth)->toBe(1)
        ->and((int) $nodes['201']->depth)->toBe(2)
        ->and($nodes['202']->network_id)->toBe('100')
        ->and((int) $nodes['105']->direct_count)->toBe(2)
        ->and((int) DB::table('network_graph_networks')->where('network_id', '100')->value('cycle_count'))->toBe(10)
        ->and($queries)->toBeLessThan(400);
});

it('turns an incremental edit that closes a cycle into a cycle network', function (): void {
    rebuildModelTreeReferrals();

    DB::table('referral_members')->where('id', 1)->update([
        'referred_by_id' => 6,
        'updated_at' => Carbon::parse('2026-02-01 00:00:00'),
    ]);

    rebuildModelTreeReferrals(false);

    $nodes = DB::table('network_graph_nodes')->whereIn('node_id', ['1', '2', '3', '4', '5', '6'])->get()->keyBy('node_id');

    expect(DB::table('network_graph_nodes')->whereNull('network_id')->count())->toBe(0)
        ->and((int) $nodes['1']->in_cycle)->toBe(1)
        ->and((int) $nodes['6']->in_cycle)->toBe(1)
        ->and((int) $nodes['3']->in_cycle)->toBe(0)
        ->and($nodes['5']->network_id)->toBe($nodes['1']->network_id)
        ->and((int) $nodes['5']->depth)->toBe(2);
});

it('keeps counts and entity flags of untouched networks on an incremental run', function (): void {
    rebuildModelTreeReferrals();

    DB::table('referral_members')->where('id', 21)->update(['updated_at' => Carbon::parse('2026-02-01 00:00:00')]);

    rebuildModelTreeReferrals(false);

    $a = DB::table('network_graph_nodes')->where('node_id', '1')->first();

    expect((int) $a->direct_count)->toBe(2)
        ->and((int) $a->downstream_count)->toBe(5);
});

it('removes deleted source rows on an incremental run', function (): void {
    rebuildModelTreeReferrals();

    DB::table('referral_members')->where('id', 6)->delete();

    rebuildModelTreeReferrals(false);

    $a = DB::table('network_graph_nodes')->where('node_id', '1')->first();

    expect(DB::table('network_graph_nodes')->where('node_id', '6')->exists())->toBeFalse()
        ->and((int) $a->downstream_count)->toBe(4)
        ->and((int) DB::table('network_graph_networks')->where('network_id', '1')->value('size'))->toBe(5);
});

it('falls back to a full rebuild when the model has no timestamp or numeric key', function (): void {
    Schema::create('referral_uuids', function (Blueprint $table): void {
        $table->string('uuid')->primary();
        $table->string('referred_by')->nullable();
    });

    DB::table('referral_uuids')->insert([
        ['uuid' => 'root', 'referred_by' => null],
        ['uuid' => 'child', 'referred_by' => 'root'],
    ]);

    NetworkGraph::tree('uuid-referrals')
        ->model(ReferralUuidMember::class)
        ->parentKey('referred_by');

    $exit = Artisan::call('network-graph:rebuild', ['graphs' => ['uuid-referrals'], '--sync' => true]);

    expect($exit)->toBe(0);

    $child = DB::table('network_graph_nodes')->where('graph', 'uuid-referrals')->where('node_id', 'child')->first();

    expect($child->network_id)->toBe('root')
        ->and((int) $child->depth)->toBe(1);
});

it('exposes convenience helpers on the bound model', function (): void {
    rebuildModelTreeReferrals();

    $b = ReferralMember::query()->findOrFail(2);
    $a = ReferralMember::query()->findOrFail(1);

    expect($b->downstreamCount())->toBe(2)
        ->and($b->directReferralCount())->toBe(1)
        ->and($b->referralDepth())->toBe(1)
        ->and($b->referralRootId())->toBe('1')
        ->and($b->isSelfReferral())->toBeFalse()
        ->and($b->referralNetwork()->count())->toBe(6)
        ->and($a->referralParentKey())->toBe('referred_by_id');
});

it('finds graph nodes by id prefix through the search contract', function (): void {
    rebuildModelTreeReferrals();

    $results = app(GraphSearch::class)->search('2', 25, true);

    expect($results)->not->toBeEmpty()
        ->and($results[0]->type)->toBe('user')
        ->and($results[0]->id)->toBe('2')
        ->and($results[0]->contextId)->toBe('1');

    $missing = app(GraphSearch::class)->search('999', 25, true);

    expect($missing)->toBeEmpty();
});
