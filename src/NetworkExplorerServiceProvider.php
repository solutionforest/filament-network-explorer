<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer;

use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Foundation\Application;
use SolutionForest\FilamentNetworkExplorer\Commands\ImportDemoGraphCommand;
use SolutionForest\FilamentNetworkExplorer\Contracts\EntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphCache;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelEntityGraphSource;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelGraphSearch;
use SolutionForest\FilamentNetworkExplorer\Sources\ReadModelReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Support\CacheGraphCache;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

final class NetworkExplorerServiceProvider extends PackageServiceProvider
{
    public const PACKAGE_NAME = 'filament-network-explorer';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::PACKAGE_NAME)
            ->hasConfigFile()
            ->hasViews('network-explorer')
            ->hasMigrations([
                '2026_11_20_000001_create_entity_clusters_table',
                '2026_11_20_000002_create_entity_cluster_members_table',
                '2026_11_20_000003_create_entity_links_table',
                '2026_11_20_000004_create_referral_closure_table',
                '2026_11_20_000005_create_referral_stats_table',
            ])
            ->runsMigrations()
            ->hasCommands([
                ImportDemoGraphCommand::class,
            ]);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(NetworkExplorerConfig::class, function (Application $app): NetworkExplorerConfig {
            /** @var ConfigRepository $config */
            $config = $app->make('config');

            return new NetworkExplorerConfig($config);
        });

        $this->app->bind(EntityGraphSource::class, ReadModelEntityGraphSource::class);
        $this->app->bind(ReferralGraphSource::class, ReadModelReferralGraphSource::class);
        $this->app->bind(GraphSearch::class, ReadModelGraphSearch::class);
        $this->app->bind(GraphCache::class, CacheGraphCache::class);
    }

    public function packageBooted(): void
    {
        FilamentAsset::register(
            [
                Js::make('network-explorer', __DIR__.'/../resources/dist/network-explorer.js')->loadedOnRequest(),
            ],
            package: self::PACKAGE_NAME,
        );
    }
}
