<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer;

use Filament\Support\Assets\Css;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Contracts\Foundation\Application;
use SolutionForest\FilamentNetworkExplorer\Commands\GenerateNetworkDataCommand;
use SolutionForest\FilamentNetworkExplorer\Commands\ImportDemoGraphCommand;
use SolutionForest\FilamentNetworkExplorer\Commands\RebuildGraphCommand;
use SolutionForest\FilamentNetworkExplorer\Contracts\EntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\FollowGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\SharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelEntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelGraphSearch;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Support\CacheGraphCache;
use SolutionForest\FilamentNetworkExplorer\Support\GraphRevision as CachedGraphRevision;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\NullFollowGraphSource;
use SolutionForest\FilamentNetworkExplorer\Support\NullSharedGraphSource;
use SolutionForest\FilamentNetworkExplorer\Support\RequestMemo;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

final class NetworkExplorerServiceProvider extends PackageServiceProvider
{
    public const PACKAGE_NAME = 'filament-network-explorer';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::PACKAGE_NAME)
            // The file is not named after the package, so it must be named here.
            ->hasConfigFile('network-explorer')
            ->hasViews('network-explorer')
            ->hasTranslations()
            ->hasMigrations([
                '2026_11_20_000001_create_entity_clusters_table',
                '2026_11_20_000002_create_entity_cluster_members_table',
                '2026_11_20_000003_create_entity_links_table',
                '2026_11_20_000004_create_referral_closure_table',
                '2026_11_20_000005_create_referral_stats_table',
                '2026_11_20_000006_create_entity_attribute_links_table',
                '2026_11_21_000007_create_network_graph_nodes_table',
                '2026_11_21_000008_create_network_graph_networks_table',
                '2026_11_21_000009_create_network_graph_meta_table',
                '2026_11_21_000010_create_network_graph_insights_table',
                '2026_11_21_000011_create_network_graph_edges_table',
                '2026_11_21_000012_create_network_graph_directed_nodes_table',
                '2026_11_21_000013_create_network_graph_communities_table',
                '2026_11_21_000014_create_network_graph_pairs_table',
                '2026_11_21_000015_create_network_graph_shared_nodes_table',
                '2026_11_21_000016_create_network_graph_shared_groups_table',
                '2026_11_21_000017_add_performance_indexes',
                '2026_11_21_000018_add_stress_test_indexes',
                '2026_11_21_000019_add_tree_depth_index',
            ])
            ->runsMigrations()
            ->hasCommands([
                GenerateNetworkDataCommand::class,
                ImportDemoGraphCommand::class,
                RebuildGraphCommand::class,
            ]);
    }

    public function packageRegistered(): void
    {
        $this->app->scoped(RequestMemo::class);
        $this->app->singleton(NetworkExplorerConfig::class, static fn (): NetworkExplorerConfig => new NetworkExplorerConfig);

        $this->app->bind(EntityGraphSource::class, ReadModelEntityGraphSource::class);
        $this->app->bind(ReferralGraphSource::class, ReadModelReferralGraphSource::class);
        $this->app->bind(FollowGraphSource::class, NullFollowGraphSource::class);
        $this->app->bind(SharedGraphSource::class, NullSharedGraphSource::class);
        $this->app->bind(GraphSearch::class, ReadModelGraphSearch::class);
        $this->app->bind(GraphCache::class, CacheGraphCache::class);
        $this->app->bind(GraphRevision::class, CachedGraphRevision::class);

        $this->app->singleton(GraphManager::class, static function (Application $app): GraphManager {
            return new GraphManager($app);
        });

        $this->registerGraphs();
    }

    public function packageBooted(): void
    {
        FilamentAsset::register(
            [
                Js::make('network-explorer', __DIR__.'/../resources/dist/network-explorer.js')->loadedOnRequest(),
                Css::make('network-explorer', __DIR__.'/../resources/css/network-explorer.css'),
            ],
            package: self::PACKAGE_NAME,
        );
    }

    /**
     * The two bundled explorers stay on the existing read-model adapters. They
     * are registered here only so the public API, the CLI and the rebuild job
     * can address them by name.
     */
    private function registerGraphs(): void
    {
        $manager = $this->app->make(GraphManager::class);

        $manager->tree('referrals')->readModel('referral');
        $manager->shared('shared-attributes')->readModel('entity');
    }
}
