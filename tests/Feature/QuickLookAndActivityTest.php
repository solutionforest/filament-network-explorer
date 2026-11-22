<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use SolutionForest\FilamentNetworkExplorer\Activity\ActivityTimeline;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\Http\QuickLookUrls;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookRelation;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\ReferralMember;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;
use SolutionForest\FilamentNetworkExplorer\Widgets\QuickLookWidget;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-01 12:00:00');

    Schema::create('referral_members', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('referred_by_id')->nullable();
        $table->timestamps();
    });

    Schema::create('rewards', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });

    Schema::create('reward_redemptions', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('user_id');
        $table->unsignedBigInteger('reward_id');
        $table->unsignedInteger('quantity')->default(1);
        $table->timestamp('redeemed_at');
        $table->index(['user_id', 'redeemed_at']);
    });

    foreach ([[1, null], [2, 1], [3, 1], [4, 2]] as [$id, $parent]) {
        DB::table('referral_members')->insert(['id' => $id, 'referred_by_id' => $parent, 'created_at' => now(), 'updated_at' => now()]);
    }

    DB::table('rewards')->insert([['id' => 10, 'name' => 'Coffee voucher'], ['id' => 11, 'name' => 'Cinema ticket'], ['id' => 12, 'name' => 'Tote bag']]);

    foreach ([
        [1, 10, 1, '2024-03-01'], [1, 10, 2, '2025-03-01'], [1, 11, 1, '2026-01-15'],
        [2, 10, 1, '2026-02-01'], [3, 12, 1, '2023-12-31'], [3, 11, 1, '2025-07-01'],
    ] as [$user, $reward, $quantity, $at]) {
        DB::table('reward_redemptions')->insert(['user_id' => $user, 'reward_id' => $reward, 'quantity' => $quantity, 'redeemed_at' => $at.' 10:00:00']);
    }

    NetworkGraph::tree('referrals')->model(ReferralMember::class)->parentKey('referred_by_id');

    NetworkGraph::activity('reward-redemptions')
        ->label('Reward redemptions')
        ->table('reward_redemptions')
        ->actor('user_id')
        ->item('reward_id')
        ->occurredAt('redeemed_at')
        ->labels('rewards')
        ->showOn('referrals');

    Artisan::call('network-graph:rebuild', ['graphs' => ['referrals'], '--sync' => true, '--full' => true]);

    $this->actingAs(new User);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('counts one user\'s activity per item and year in one query', function (): void {
    $timeline = app(ActivityTimeline::class);
    $definition = NetworkGraph::activities()[0];

    $queries = 0;
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries += (int) str_contains($query->sql, 'reward_redemptions" WHERE');
    });

    $report = $timeline->report($definition, '1', 3);

    expect($queries)->toBe(1)
        ->and($report->years)->toBe([2024, 2025, 2026])
        ->and($report->total())->toBe(3)
        ->and($report->yearTotal(2026))->toBe(1)
        ->and($report->items[0])->toBe([
            'id' => '10',
            'label' => 'Coffee voucher',
            'by_year' => [2024 => 1, 2025 => 1, 2026 => 0],
            'count' => 2,
        ])
        ->and($report->items[1]['label'])->toBe('Cinema ticket')
        ->and($timeline->report($definition, '99', 3)->isEmpty())->toBeTrue();
});

it('builds a tree quick look with parent, children and yearly activity', function (): void {
    $look = NetworkGraph::quickLook('referrals', '1');

    expect($look)->not->toBeNull()
        ->and($look?->groupId)->toBe('1')
        ->and($look?->stats['Direct referrals'])->toBe(2)
        ->and($look?->stats['Total downstream'])->toBe(3)
        ->and(array_map(fn (QuickLookRelation $relation): string => $relation->id, $look?->relationsOfType('child') ?? []))->toBe(['2', '3'])
        ->and($look?->activity[0]->total())->toBe(3);

    $child = NetworkGraph::quickLook('referrals', '4');

    expect($child?->relationsOfType('parent')[0]->id ?? null)->toBe('2')
        ->and(NetworkGraph::quickLook('referrals', 'missing'))->toBeNull()
        ->and(NetworkGraph::quickLook('unknown-graph', '1'))->toBeNull();
});

it('links the quick look to the explorer deep link', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $plugin = Filament::getPanel('admin')->getPlugin(NetworkExplorerPlugin::ID);
    $look = NetworkGraph::quickLook('referrals', '4');

    expect($plugin)->toBeInstanceOf(NetworkExplorerPlugin::class);

    $url = $plugin instanceof NetworkExplorerPlugin && $look !== null ? app(QuickLookUrls::class)->fullView($look, $plugin) : null;

    expect($url)->toContain('/admin/referral-network-explorer')
        ->and($url)->toContain('focus=1');
});

it('opens the quick look dialog from the widget', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $widget = Livewire::test(QuickLookWidget::class, ['graph' => 'referrals'])
        ->assertSee('Referrals')
        ->assertSee('Largest downstream first')
        ->set('search', '4')
        ->assertSee("node: '4'", false)
        ->assertDontSee("node: '2'", false)
        ->mountAction('quickLook', ['node' => '1'])
        ->assertActionMounted('quickLook');

    $html = quickLookModalHtml($widget);

    expect($html)->toContain('Direct referrals')
        ->and($html)->toContain('Coffee voucher')
        ->and($html)->not->toContain('Open full view');

    // "Open full view" sits in the modal footer, next to Close.
    $footer = array_values($widget->instance()->getMountedAction()?->getExtraModalFooterActions() ?? []);

    expect($footer)->toHaveCount(1)
        ->and($footer[0]->getLabel())->toBe('Open full view')
        ->and($footer[0]->getUrl())->toContain('focus=1');
});

function quickLookModalHtml(mixed $widget): string
{
    $action = $widget->instance()->getMountedAction();
    $content = $action?->getModalContent();

    return $content instanceof View ? $content->render() : '';
}

it('hides raw ids in the client quick look widget', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('client'));

    $handle = app(ClientIdCodec::class)->handle('1');

    $widget = Livewire::test(QuickLookWidget::class, ['graph' => 'referrals'])
        ->assertSee(app(ClientIdCodec::class)->label('1'))
        ->assertDontSee("node: '1'", false)
        ->mountAction('quickLook', ['node' => $handle]);

    $html = quickLookModalHtml($widget);

    expect($html)->toContain('Direct referrals')
        ->and($html)->toContain(app(ClientIdCodec::class)->label('2'));
});

it('renders the quick look page', function (): void {
    $this->get('/admin/network-quick-look')->assertOk()->assertSee('Quick look');
});

it('builds directed and shared quick looks from the read model', function (): void {
    NetworkGraph::directed('follows')->pivot('follows', from: 'follower_id', to: 'followee_id');
    NetworkGraph::shared('co-play')->pivot('match_players', node: 'user_id', via: 'match_id');

    $now = now();

    DB::table('network_graph_directed_nodes')->insert([
        'graph' => 'follows', 'node_id' => '1', 'in_degree' => 2, 'out_degree' => 1, 'mutual_count' => 1,
        'community_id' => 'c-1', 'created_at' => $now, 'updated_at' => $now,
    ]);

    foreach ([['1', '2', true], ['2', '1', true], ['3', '1', false]] as [$from, $to, $mutual]) {
        DB::table('network_graph_edges')->insert(['graph' => 'follows', 'from_id' => $from, 'to_id' => $to, 'mutual' => $mutual, 'created_at' => $now, 'updated_at' => $now]);
    }

    DB::table('network_graph_shared_nodes')->insert([
        'graph' => 'co-play', 'node_id' => '5', 'shared_count' => 9, 'partner_count' => 2, 'repeat_partner_count' => 1,
        'group_id' => 'g-1', 'created_at' => $now, 'updated_at' => $now,
    ]);

    foreach ([['5', '7', 3], ['4', '5', 6]] as [$a, $b, $weight]) {
        DB::table('network_graph_pairs')->insert(['graph' => 'co-play', 'node_a' => $a, 'node_b' => $b, 'weight' => $weight, 'created_at' => $now, 'updated_at' => $now]);
    }

    $follow = NetworkGraph::quickLook('follows', '1');
    $shared = NetworkGraph::quickLook('co-play', '5');

    expect($follow?->stats['Followers'])->toBe(2)
        ->and($follow?->groupId)->toBe('c-1')
        ->and($follow?->relationsOfType('follows')[0]->mutual ?? null)->toBeTrue()
        ->and(count($follow?->relationsOfType('follower') ?? []))->toBe(2)
        ->and($shared?->groupId)->toBe('g-1')
        ->and(array_map(fn (QuickLookRelation $relation): array => [$relation->id, $relation->weight], $shared?->relations ?? []))->toBe([['4', 6], ['7', 3]]);
});
