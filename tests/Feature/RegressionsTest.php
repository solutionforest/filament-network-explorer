<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use SolutionForest\FilamentNetworkExplorer\Actions\QuickLookAction;
use SolutionForest\FilamentNetworkExplorer\Actions\RelatedGraphAction;
use SolutionForest\FilamentNetworkExplorer\Database\Seeders\DemoGraphSeeder;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerServiceProvider;
use SolutionForest\FilamentNetworkExplorer\QuickLook\QuickLookService;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;
use SolutionForest\FilamentNetworkExplorer\Widgets\QuickLookWidget;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app(DemoGraphSeeder::class)->run();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(new User);
});

function regressionPlugin(string $panel = 'admin'): NetworkExplorerPlugin
{
    return Filament::getPanel($panel)->getPlugin(NetworkExplorerPlugin::ID);
}

function regressionRoot(): string
{
    return (string) DB::table('referral_stats')->orderBy('network_id')->value('root_id');
}

it('loads the package configuration', function (): void {
    expect(config('network-explorer.tables.entity_clusters'))->toBe('entity_clusters')
        ->and(config('network-explorer.cache.ttl'))->toBe(300);
});

it('publishes the configuration under the documented tag', function (): void {
    expect(ServiceProvider::pathsToPublish(NetworkExplorerServiceProvider::class, 'filament-network-explorer-config'))
        ->toContain(config_path('network-explorer.php'));
});

it('does not let the browser switch the quick look graph', function (): void {
    Livewire::test(QuickLookWidget::class, ['graph' => 'referrals'])->set('graph', 'shared-attributes');
})->throws(CannotUpdateLockedPropertyException::class);

it('does not let the browser raise the quick look limit', function (): void {
    Livewire::test(QuickLookWidget::class, ['graph' => 'referrals'])->set('limit', 50);
})->throws(CannotUpdateLockedPropertyException::class);

it('does not look up raw ids sent by a client browser', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('client'));

    $action = Livewire::test(QuickLookWidget::class, ['graph' => 'referrals'])
        ->mountAction('quickLook', ['node' => regressionRoot()])
        ->instance()
        ->getMountedAction();

    expect($action?->getNodeId())->toBeNull();
});

it('still looks up handles sent by a client browser', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('client'));

    $action = Livewire::test(QuickLookWidget::class, ['graph' => 'referrals'])
        ->mountAction('quickLook', ['node' => app(ClientIdCodec::class)->handle(regressionRoot())])
        ->instance()
        ->getMountedAction();

    expect($action?->getNodeId())->toBe(regressionRoot());
});

it('omits referral data from the overview when the referral explorer is off', function (): void {
    regressionPlugin()->referralExplorer(false);

    $this->getJson('/admin/network-explorer/overview')
        ->assertOk()
        ->assertJsonPath('referral.networks', [])
        ->assertDontSee(regressionRoot());
});

it('omits entity data from the overview when the entity map is off', function (): void {
    regressionPlugin()->entityMap(false);

    $this->getJson('/admin/network-explorer/overview')
        ->assertOk()
        ->assertJsonPath('entity_map.clusters', []);
});

it('does not serve a network when the referral explorer is off', function (): void {
    regressionPlugin()->referralExplorer(false);
    $network = DB::table('referral_stats')->value('network_id');

    $this->getJson('/admin/network-explorer/networks/'.$network)->assertNotFound();
});

it('does not return referral users from search when the referral explorer is off', function (): void {
    regressionPlugin()->referralExplorer(false);

    $types = array_column($this->getJson('/admin/network-explorer/search?q='.urlencode(regressionRoot()))->assertOk()->json('results'), 'type');

    expect($types)->not->toContain('user')->not->toContain('network');
});

it('does not return entities from search when the entity map is off', function (): void {
    regressionPlugin()->entityMap(false);
    $entity = DB::table('entity_cluster_members')->value('entity_id');

    $types = array_column($this->getJson('/admin/network-explorer/search?q='.urlencode((string) $entity))->assertOk()->json('results'), 'type');

    expect($types)->not->toContain('entity');
});

it('does not reuse an unredacted cached payload once redaction is on', function (): void {
    $this->getJson('/admin/network-explorer/overview')->assertOk()->assertJsonPath('redact_identifiers', false);
    regressionPlugin()->clientView();

    $this->getJson('/admin/network-explorer/overview')->assertOk()->assertJsonPath('redact_identifiers', true);
});

it('applies the authorization ability to the quick look action', function (): void {
    config()->set('network-explorer.authorization.ability', 'view-networks');
    Gate::define('view-networks', fn (User $user): bool => false);

    expect(QuickLookAction::make()->node('1')->isVisible())->toBeFalse();
});

it('applies the authorization ability to the related graph action', function (): void {
    config()->set('network-explorer.authorization.ability', 'view-networks');
    Gate::define('view-networks', fn (User $user): bool => false);

    expect(RelatedGraphAction::make()->graph('referrals')->node('1')->isVisible())->toBeFalse();
});

it('applies the authorization ability to the quick look widget', function (): void {
    config()->set('network-explorer.authorization.ability', 'view-networks');
    Gate::define('view-networks', fn (User $user): bool => false);

    expect(QuickLookWidget::canView())->toBeFalse()
        ->and((new QuickLookWidget)->getNodes())->toBe([]);
});

it('lists nodes of the imported referral graph in quick look', function (): void {
    $ids = array_column(app(QuickLookService::class)->find('referrals'), 'id');

    expect($ids)->toContain(regressionRoot());
});

it('opens a quick look for the imported referral graph', function (): void {
    $look = NetworkGraph::quickLook('referrals', regressionRoot());
    $network = DB::table('referral_stats')->orderBy('network_id')->value('network_id');

    expect($look?->groupId)->toBe($network)
        ->and(app(QuickLookService::class)->focusId('referrals', regressionRoot()))->toBe($network);
});

it('notices a table created after the first lookup in a long running worker', function (): void {
    $config = app(NetworkExplorerConfig::class);

    expect($config->hasTable('late_table'))->toBeFalse();

    Schema::create('late_table', fn ($table) => $table->id());

    expect($config->hasTable('late_table'))->toBeTrue();
});
