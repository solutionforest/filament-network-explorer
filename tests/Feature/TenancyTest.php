<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Actions\QuickLookAction;
use SolutionForest\FilamentNetworkExplorer\Actions\RelatedGraphAction;
use SolutionForest\FilamentNetworkExplorer\Database\Seeders\DemoGraphSeeder;
use SolutionForest\FilamentNetworkExplorer\Http\RelatedGraphLinks;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Pages\EntityRelationshipMap;
use SolutionForest\FilamentNetworkExplorer\Pages\NetworkQuickLook;
use SolutionForest\FilamentNetworkExplorer\Pages\ReferralNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\Team;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;
use SolutionForest\FilamentNetworkExplorer\Widgets\QuickLookWidget;
use SolutionForest\FilamentNetworkExplorer\Widgets\ReferralNetworkExplorerWidget;

uses(RefreshDatabase::class);

function tenantPanel(NetworkExplorerPlugin $plugin, bool $tenancy = true): NetworkExplorerPlugin
{
    $panel = Panel::make()->id('tenant-test')->path('tenant-test');

    if ($tenancy) {
        $panel->tenant(Team::class);
    }

    $panel->plugin($plugin);
    Filament::setCurrentPanel($panel);

    return $plugin;
}

it('shows nothing in a tenant panel by default', function (): void {
    $plugin = tenantPanel(NetworkExplorerPlugin::make());

    expect($plugin->isBlockedByTenancy())->toBeTrue()
        ->and($plugin->hasEntityMap())->toBeFalse()
        ->and($plugin->hasReferralExplorer())->toBeFalse()
        ->and($plugin->getEnabledExplorers())->toBe([])
        ->and(EntityRelationshipMap::canAccess())->toBeFalse()
        ->and(ReferralNetworkExplorer::canAccess())->toBeFalse()
        ->and(NetworkQuickLook::canAccess())->toBeFalse()
        ->and(ReferralNetworkExplorerWidget::canView())->toBeFalse()
        ->and(QuickLookWidget::canView())->toBeFalse()
        ->and(app(RelatedGraphLinks::class)->supports('referrals', $plugin))->toBeFalse();
});

it('hides the table actions and their data in a tenant panel', function (): void {
    app(DemoGraphSeeder::class)->run();
    tenantPanel(NetworkExplorerPlugin::make());
    $this->actingAs(new User);

    $root = (string) DB::table('referral_stats')->value('root_id');
    $quickLook = QuickLookAction::make()->graph('referrals')->node($root);

    expect($quickLook->isVisible())->toBeFalse()
        ->and($quickLook->getQuickLook())->toBeNull()
        ->and(RelatedGraphAction::make()->graph('referrals')->node($root)->isVisible())->toBeFalse()
        ->and((new QuickLookWidget(['graph' => 'referrals']))->getNodes())->toBe([]);
});

it('shows the graphs once a tenant panel opts in', function (): void {
    $plugin = tenantPanel(NetworkExplorerPlugin::make()->sharedAcrossTenants());

    expect($plugin->isBlockedByTenancy())->toBeFalse()
        ->and($plugin->hasReferralExplorer())->toBeTrue()
        ->and(ReferralNetworkExplorer::canAccess())->toBeTrue()
        ->and(QuickLookWidget::canView())->toBeTrue();
});

it('evaluates the opt-in closure per request', function (): void {
    $shared = false;
    $plugin = tenantPanel(NetworkExplorerPlugin::make()->sharedAcrossTenants(function () use (&$shared): bool {
        return $shared;
    }));

    expect($plugin->hasReferralExplorer())->toBeFalse();

    $shared = true;

    expect($plugin->hasReferralExplorer())->toBeTrue();
});

it('still registers the pages, so tenancy can be set after the plugin', function (): void {
    $panel = Panel::make()->id('late-tenant')->path('late-tenant');
    $panel->plugin(NetworkExplorerPlugin::make());
    $panel->tenant(Team::class);

    expect($panel->getPages())->toContain(ReferralNetworkExplorer::class);
});

it('leaves panels without tenancy unchanged', function (): void {
    $plugin = tenantPanel(NetworkExplorerPlugin::make(), tenancy: false);

    expect($plugin->isBlockedByTenancy())->toBeFalse()
        ->and($plugin->hasReferralExplorer())->toBeTrue();
});
