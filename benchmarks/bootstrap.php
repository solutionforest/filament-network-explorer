<?php

declare(strict_types=1);

/**
 * Boots a Testbench application for the benchmark harness.
 *
 * The harness is deliberately outside the Pest suite: it needs a real file
 * database, millions of rows and a long wall-clock budget. It reuses the
 * workbench panel so the measured endpoints go through the same Filament
 * middleware chain (and therefore the same query/caching path) as production.
 */

use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\QueryBuilder\QueryBuilderServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Livewire\LivewireServiceProvider;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;
use SolutionForest\FilamentNetworkExplorer\NetworkExplorerServiceProvider;
use Workbench\App\Models\User;
use Workbench\App\Providers\AdminPanelProvider;
use Workbench\App\Providers\GraphRegistrationProvider;

require_once __DIR__.'/../vendor/autoload.php';

/**
 * @return array<string, mixed>
 */
function benchmark_database(): array
{
    $driver = getenv('BENCH_DRIVER') ?: 'sqlite';

    $config = [
        'driver' => $driver,
        'prefix' => '',
        'foreign_key_constraints' => false,
    ];

    if ($driver === 'sqlite') {
        $path = getenv('BENCH_DB_DATABASE') ?: __DIR__.'/storage/bench.sqlite';

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        if (! is_file($path)) {
            touch($path);
        }

        return $config + ['database' => $path];
    }

    $options = $driver === 'mysql' || $driver === 'mariadb'
        ? [PDO::MYSQL_ATTR_LOCAL_INFILE => true]
        : [];

    return $config + [
        'options' => $options,
        'host' => getenv('BENCH_DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('BENCH_DB_PORT') ?: ($driver === 'pgsql' ? 5432 : 3306)),
        'database' => getenv('BENCH_DB_DATABASE') ?: 'bench',
        'username' => getenv('BENCH_DB_USERNAME') ?: ($driver === 'pgsql' ? 'postgres' : 'root'),
        'password' => getenv('BENCH_DB_PASSWORD') ?: ($driver === 'pgsql' ? 'postgres' : ''),
        'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
        'collation' => $driver === 'pgsql' ? null : 'utf8mb4_unicode_ci',
        'sslmode' => 'prefer',
    ];
}

/**
 * @param  array<int, class-string>  $providers
 */
function benchmark_app(array $database): Application
{
    $providers = [
        SupportServiceProvider::class,
        ActionsServiceProvider::class,
        SchemasServiceProvider::class,
        FormsServiceProvider::class,
        InfolistsServiceProvider::class,
        NotificationsServiceProvider::class,
        QueryBuilderServiceProvider::class,
        TablesServiceProvider::class,
        WidgetsServiceProvider::class,
        FilamentServiceProvider::class,
        LivewireServiceProvider::class,
        NetworkExplorerServiceProvider::class,
        GraphRegistrationProvider::class,
        AdminPanelProvider::class,
    ];

    $app = Orchestra\Testbench\Foundation\Application::create(
        basePath: __DIR__.'/../vendor/orchestra/testbench-core/laravel',
        options: ['extra' => ['providers' => $providers, 'dont-discover' => ['*']]],
    );

    $app->make(Kernel::class)->bootstrap();

    $config = $app->make('config');
    $config->set('app.key', 'base64:YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=');
    $config->set('app.env', 'benchmark');
    $config->set('database.default', 'bench');
    $config->set('database.connections.bench', $database);
    $config->set('cache.default', 'array');
    $config->set('session.driver', 'array');
    $config->set('queue.default', 'sync');
    $config->set('network-explorer.views.entity_map', true);
    $config->set('network-explorer.views.referral_explorer', true);
    $config->set('network-explorer.views.follow_explorer', true);
    $config->set('network-explorer.views.shared_explorer', true);

    NetworkGraph::tree('referrals')
        ->model(User::class)
        ->parentKey('referred_by_id');

    return $app;
}
