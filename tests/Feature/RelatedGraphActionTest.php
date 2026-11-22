<?php

declare(strict_types=1);

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use SolutionForest\FilamentNetworkExplorer\Actions\RelatedGraphAction;
use SolutionForest\FilamentNetworkExplorer\Actions\RelatedGraphPresentation;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Http\QuickLookUrls;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookService;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\RelatedGraphHost;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Schema::create('follows', function (Blueprint $table): void {
        $table->id();
        $table->string('follower_id', 191);
        $table->string('followee_id', 191);
        $table->timestamps();
    });

    NetworkGraph::directed('follows')
        ->pivot('follows', from: 'follower_id', to: 'followee_id');

    foreach ([['1', '2'], ['2', '1'], ['3', '1']] as [$from, $to]) {
        DB::table('follows')->insert([
            'follower_id' => $from,
            'followee_id' => $to,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    Artisan::call('network-graph:rebuild', [
        'graphs' => ['follows'],
        '--sync' => true,
        '--full' => true,
    ]);

    NetworkGraph::shared('co-play')
        ->pivot('match_players', node: 'user_id', via: 'match_id');

    $now = now();

    DB::table('network_graph_nodes')->insert([
        'graph' => 'referrals', 'node_id' => '4', 'parent_id' => '2', 'network_id' => 'network-1',
        'root_id' => '1', 'depth' => 2, 'direct_count' => 0, 'downstream_count' => 0,
        'created_at' => $now, 'updated_at' => $now,
    ]);

    DB::table('network_graph_shared_nodes')->insert([
        'graph' => 'co-play', 'node_id' => '5', 'shared_count' => 4, 'partner_count' => 1,
        'repeat_partner_count' => 0, 'group_id' => 'group-1', 'created_at' => $now, 'updated_at' => $now,
    ]);

    $this->actingAs(new User);
});

function relatedGraphPlugin(): NetworkExplorerPlugin
{
    $plugin = Filament::getPanel('admin')->getPlugin(NetworkExplorerPlugin::ID);

    expect($plugin)->toBeInstanceOf(NetworkExplorerPlugin::class);

    return $plugin;
}

function relatedGraphModalHtml(mixed $host): string
{
    $action = $host->instance()->getMountedAction();
    $content = $action?->getModalContent();

    // The content is rendered here after the simulated Livewire request ended.
    // Filament 5.12 refuses to mount a child component on a Livewire route
    // without a live parent, so render it as the fresh render it really is.
    request()->setRouteResolver(static fn (): ?object => null);

    return $content instanceof View ? $content->render() : '';
}

it('picks the graph from its kind', function (): void {
    expect(RelatedGraphAction::make()->kind('directed')->getGraphName())->toBe('follows')
        ->and(RelatedGraphAction::make()->kind(GraphKind::Shared)->getGraphName())->toBe('co-play')
        ->and(RelatedGraphAction::make()->kind(GraphKind::Tree)->getGraphName())->toBe('referrals');
});

it('resolves the focus id for each graph kind', function (): void {
    $lookups = app(QuickLookService::class);

    expect($lookups->focusId('follows', '1'))->toBe('1')
        ->and($lookups->focusId('referrals', '4'))->toBe('network-1')
        ->and($lookups->focusId('co-play', '5'))->toBe('group-1')
        ->and($lookups->focusId('follows', 'missing'))->toBeNull()
        ->and($lookups->focusId('unknown', '1'))->toBeNull();
});

it('opens the follow graph in a slide-over drawer', function (): void {
    relatedGraphPlugin()->followExplorer(true);

    $host = Livewire::test(RelatedGraphHost::class, ['graph' => 'follows', 'node' => '1'])
        ->mountAction('relatedGraph')
        ->assertActionMounted('relatedGraph');

    $html = relatedGraphModalHtml($host);

    expect($html)->toContain('following-network-explorer-widget')
        ->and($html)->toContain('&quot;focus&quot;:&quot;1&quot;');

    $action = $host->instance()->getMountedAction();

    $footer = $action instanceof Action
        ? array_values($action->getExtraModalFooterActions())
        : [];

    expect($action?->getModalWidth())->toBe(Width::SevenExtraLarge)
        ->and($action?->isModalSlideOver())->toBeTrue()
        ->and($footer)->toHaveCount(1)
        ->and($footer[0]->getLabel())->toBe('Open full view')
        ->and($footer[0]->getUrl())->toContain('/admin/following-network-explorer');
});

it('shows a message when the node is not in the graph yet', function (): void {
    relatedGraphPlugin()->followExplorer(true);

    $host = Livewire::test(RelatedGraphHost::class, ['graph' => 'follows', 'node' => 'missing'])
        ->mountAction('relatedGraph')
        ->assertActionMounted('relatedGraph');

    expect(relatedGraphModalHtml($host))->toContain('not in the graph yet');
});

it('links the page presentation to the redirect route', function (): void {
    relatedGraphPlugin()->followExplorer(true);

    $host = Livewire::test(RelatedGraphHost::class, [
        'graph' => 'follows',
        'node' => '1',
        'presentation' => 'page',
    ]);

    $action = $host->instance()->relatedGraphAction();

    expect($action->getPresentation())->toBe(RelatedGraphPresentation::Page)
        ->and($action->hasModalContent())->toBeFalse()
        ->and($action->getPageUrl())->toContain('/admin/network-explorer/related/follows/1')
        ->and($action->getUrl())->toContain('/admin/network-explorer/related/follows/1');
});

it('redirects to the explorer focused on the node', function (): void {
    relatedGraphPlugin()->followExplorer(true)->referralExplorer(true)->sharedExplorer(true);

    $this->get('/admin/network-explorer/related/follows/1')
        ->assertRedirect()
        ->assertRedirectContains('/admin/following-network-explorer')
        ->assertRedirectContains('focus=1');

    $this->get('/admin/network-explorer/related/referrals/4')
        ->assertRedirect()
        ->assertRedirectContains('/admin/referral-network-explorer')
        ->assertRedirectContains('focus=network-1');

    $this->get('/admin/network-explorer/related/co-play/5')
        ->assertRedirect()
        ->assertRedirectContains('/admin/shared-network-explorer')
        ->assertRedirectContains('focus=group-1');
});

it('hides the action for a graph the panel does not show', function (): void {
    relatedGraphPlugin()->followExplorer(false);

    $action = RelatedGraphAction::make()->graph('follows');

    expect($action->isSupported())->toBeFalse()
        ->and($action->isVisible())->toBeFalse();

    relatedGraphPlugin()->followExplorer(true);

    expect($action->isSupported())->toBeTrue();
});

it('keeps raw ids out of client panel links and handles', function (): void {
    $client = Filament::getPanel('client');
    $plugin = $client->getPlugin(NetworkExplorerPlugin::ID);

    expect($plugin)->toBeInstanceOf(NetworkExplorerPlugin::class);

    if (! $plugin instanceof NetworkExplorerPlugin) {
        return;
    }

    $plugin->followExplorer(true);
    Filament::setCurrentPanel($client);

    $handle = app(ClientIdCodec::class)->handle('1');

    $action = RelatedGraphAction::make()->graph('follows')->node($handle)->page();
    $url = $action->getPageUrl();

    expect($url)->toBeString()
        ->and($url)->toContain('/client/network-explorer/related/follows/'.$handle)
        ->and($url)->not->toContain('/follows/1');

    $this->get('/client/network-explorer/related/follows/'.$handle)
        ->assertRedirect()
        ->assertRedirectContains('/client/following-network-explorer')
        ->assertRedirectContains('focus='.$handle);
});

it('keeps the quick look full view link working through the shared resolver', function (): void {
    relatedGraphPlugin()->referralExplorer(true);

    $look = NetworkGraph::quickLook('referrals', '4');

    expect($look)->not->toBeNull();

    $url = $look === null ? null : app(QuickLookUrls::class)->fullView($look, relatedGraphPlugin());

    expect($url)->toContain('/admin/referral-network-explorer')
        ->and($url)->toContain('focus=network-1');
});
