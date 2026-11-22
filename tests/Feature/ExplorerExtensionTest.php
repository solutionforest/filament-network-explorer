<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use SolutionForest\FilamentNetworkExplorer\Actions\RelatedGraphAction;
use SolutionForest\FilamentNetworkExplorer\Explorers\FollowExplorer;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\Http\RelatedGraphLinks;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerPlugin;
use SolutionForest\FilamentNetworkExplorer\Pages\FollowingNetworkExplorer;
use SolutionForest\FilamentNetworkExplorer\Pages\NetworkQuickLook;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\Explorers\PaymentExplorer;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\Explorers\PaymentExplorerPage;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\Explorers\PaymentExplorerWidget;

function explorerPanel(NetworkExplorerPlugin $plugin, string $id = 'extension'): Panel
{
    $panel = Panel::make()->id($id)->plugin($plugin);
    Filament::setCurrentPanel($panel);

    return $panel;
}

it('registers a custom explorer page', function (): void {
    $panel = explorerPanel(NetworkExplorerPlugin::make()->explorers([PaymentExplorer::class]));

    expect($panel->getPages())->toContain(PaymentExplorerPage::class)
        ->and(PaymentExplorerPage::canAccess())->toBeTrue()
        ->and(PaymentExplorerPage::getNavigationLabel())->toBe('Payment Explorer')
        ->and((new PaymentExplorerPage)->getGraphWidget())->toBe(PaymentExplorerWidget::class);
});

it('serves a custom explorer in both panel modes', function (): void {
    explorerPanel(NetworkExplorerPlugin::make()->clientView()->explorers([PaymentExplorer::class]));

    expect(PaymentExplorerPage::canAccess())->toBeTrue();
});

it('gives a custom explorer the related graph action and a quick look', function (): void {
    NetworkGraph::directed('payments')->pivot('payments', from: 'payer_id', to: 'payee_id');

    $plugin = NetworkExplorerPlugin::make()->followExplorer(false)->explorers([PaymentExplorer::class]);
    explorerPanel($plugin);

    expect(app(RelatedGraphLinks::class)->supports('payments', $plugin))->toBeTrue()
        ->and(RelatedGraphAction::make()->kind('directed')->getGraphName())->toBe('payments')
        ->and((new NetworkQuickLook)->getGraphs())->toContain('payments');
});

it('replaces a bundled explorer by registering the same id', function (): void {
    $plugin = NetworkExplorerPlugin::make()->followExplorer()->explorers([
        FollowExplorer::make()->navigationLabel('Fans')->navigationIcon(Heroicon::OutlinedStar)->navigationSort(3),
    ]);
    explorerPanel($plugin);

    expect($plugin->getExplorers())->toHaveCount(4)
        ->and(FollowingNetworkExplorer::getNavigationLabel())->toBe('Fans')
        ->and(FollowingNetworkExplorer::getNavigationIcon())->toBe(Heroicon::OutlinedStar)
        ->and(FollowingNetworkExplorer::getNavigationSort())->toBe(3)
        ->and((new FollowingNetworkExplorer)->getTitle())->toBe('Fans');
});

it('keeps explorer changes inside one panel', function (): void {
    explorerPanel(NetworkExplorerPlugin::make()->explorers([FollowExplorer::make()->navigationLabel('Fans')]), 'one');
    explorerPanel(NetworkExplorerPlugin::make(), 'two');

    expect(FollowingNetworkExplorer::getNavigationLabel())->toBe('Following network explorer');
});

it('evaluates a visibility closure on each request', function (): void {
    $allowed = false;

    $panel = explorerPanel(NetworkExplorerPlugin::make()->followExplorer(function () use (&$allowed): bool {
        return $allowed;
    }));

    expect($panel->getPages())->toContain(FollowingNetworkExplorer::class)
        ->and(FollowingNetworkExplorer::canAccess())->toBeFalse();

    $allowed = true;

    expect(FollowingNetworkExplorer::canAccess())->toBeTrue();
});

it('supports hiding an explorer on the explorer itself', function (): void {
    $plugin = NetworkExplorerPlugin::make()->explorers([FollowExplorer::make()->hidden(fn (): bool => true)]);
    explorerPanel($plugin);

    expect($plugin->hasFollowExplorer())->toBeFalse();
});

it('evaluates plugin option closures', function (): void {
    $plugin = NetworkExplorerPlugin::make()
        ->navigationGroup(fn (): string => 'Risk')
        ->cacheTtl(fn (): int => 12)
        ->maxNodesPerView(fn (): int => 34);

    expect($plugin->getNavigationGroup())->toBe('Risk')
        ->and($plugin->getCacheTtl())->toBe(12)
        ->and($plugin->getMaxNodesPerView())->toBe(34);
});

it('can be configured globally like other Filament components', function (): void {
    NetworkExplorerPlugin::configureUsing(
        fn (NetworkExplorerPlugin $plugin) => $plugin->cacheTtl(9),
        during: fn () => expect(NetworkExplorerPlugin::make()->getCacheTtl())->toBe(9),
    );

    expect(NetworkExplorerPlugin::make()->getCacheTtl())->toBe(300);
});

it('translates the bundled labels', function (): void {
    app('translator')->addLines(
        ['network-explorer.explorers.follow-explorer.admin.label' => '追蹤關係'],
        'zh_HK',
        'filament-network-explorer',
    );
    app()->setLocale('zh_HK');
    explorerPanel(NetworkExplorerPlugin::make());

    expect(FollowingNetworkExplorer::getNavigationLabel())->toBe('追蹤關係');
});

it('names the plugin of the current panel', function (): void {
    $plugin = NetworkExplorerPlugin::make();
    explorerPanel($plugin);

    expect(NetworkExplorerPlugin::get())->toBe($plugin);

    Filament::setCurrentPanel(null);

    expect(NetworkExplorerPlugin::current())->toBeNull();
});
