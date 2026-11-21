#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace Benchmarks;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Generators\BulkLoader;
use SolutionForest\FilamentNetworkExplorer\Generators\DataGenerationOptions;
use SolutionForest\FilamentNetworkExplorer\Generators\NetworkDataGenerator;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use Workbench\App\Models\User;

require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/schema.php';
require_once __DIR__.'/lib/Stats.php';
require_once __DIR__.'/lib/Report.php';

/**
 * @param  array<string, mixed>  $options
 */
function option(array $options, string $name, int|string|null $default = null): int|string|null
{
    return array_key_exists($name, $options) ? $options[$name] : $default;
}

/**
 * @return array<string, mixed>
 */
function parse_options(): array
{
    $parsed = getopt('', [
        'users:', 'follows-per-user:', 'match-players:', 'players-per-match:', 'iterations:',
        'regenerate', 'skip-schema', 'no-write', 'results::', 'search-term::',
    ]);

    if ($parsed === false) {
        fwrite(STDERR, "Unable to parse options.\n");
        exit(1);
    }

    return $parsed;
}

/**
 * The first id of the largest read-model row of a kind.
 */
function largest_id(string $table, string $column, string $orderColumn, string $graph): ?string
{
    $row = DB::table($table)
        ->where('graph', $graph)
        ->orderByDesc($orderColumn)
        ->first();

    if (! is_object($row)) {
        return null;
    }

    $value = ((array) $row)[$column] ?? null;

    return is_scalar($value) ? (string) $value : null;
}

/**
 * @return array{status: int, body: string}
 */
function handle(Application $app, string $uri): array
{
    $kernel = $app->make(HttpKernel::class);
    $request = Request::create($uri, 'GET', [], [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_HOST' => 'localhost',
    ]);

    $response = $kernel->handle($request);

    return ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent()];
}

function table_rows(string $table): int
{
    if (! Schema::hasTable($table)) {
        return 0;
    }

    return DB::table($table)->count();
}

function cpu_cores(): int
{
    if (is_file('/proc/cpuinfo')) {
        return substr_count((string) file_get_contents('/proc/cpuinfo'), 'processor');
    }

    if (PHP_OS_FAMILY === 'Darwin') {
        return (int) trim((string) shell_exec('sysctl -n hw.ncpu'));
    }

    return (int) trim((string) shell_exec('getconf _NPROCESSORS_ONLN 2>/dev/null'));
}

function database_size(Application $app): string
{
    $driver = DB::connection()->getDriverName();

    try {
        if ($driver === 'sqlite') {
            $path = (string) DB::connection()->getDatabaseName();
            $bytes = is_file($path) ? (int) filesize($path) : 0;
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            $row = DB::selectOne(
                'SELECT SUM(data_length + index_length) AS bytes FROM information_schema.tables WHERE table_schema = DATABASE()',
            );
            $bytes = is_object($row) ? (int) (((array) $row)['bytes'] ?? 0) : 0;
        } else {
            $row = DB::selectOne('SELECT pg_database_size(current_database()) AS bytes');
            $bytes = is_object($row) ? (int) (((array) $row)['bytes'] ?? 0) : 0;
        }
    } catch (\Throwable) {
        return 'unknown';
    }

    return Stats::humanBytes($bytes);
}

function server_version(): string
{
    try {
        $row = match (DB::connection()->getDriverName()) {
            'sqlite' => DB::selectOne('SELECT sqlite_version() AS version'),
            'mysql', 'mariadb' => DB::selectOne('SELECT VERSION() AS version'),
            default => DB::selectOne('SHOW server_version'),
        };
    } catch (\Throwable) {
        return 'unknown';
    }

    if (! is_object($row)) {
        return 'unknown';
    }

    $data = (array) $row;

    return (string) ($data['version'] ?? $data['server_version'] ?? 'unknown');
}

// The rebuild harness holds a graph's node map and its payloads in memory.
ini_set('memory_limit', getenv('BENCH_MEMORY_LIMIT') ?: '1G');

$options = parse_options();
$users = (int) option($options, 'users', 50_000);
$followsPerUser = (int) option($options, 'follows-per-user', 20);
$matchPlayers = (int) option($options, 'match-players', 200_000);
$playersPerMatch = (int) option($options, 'players-per-match', 10);
$iterations = max(3, (int) option($options, 'iterations', 20));
$regenerate = array_key_exists('regenerate', $options);

$app = benchmark_app(benchmark_database());

if (! array_key_exists('skip-schema', $options)) {
    benchmark_create_schema();
    Artisan::call('migrate', [
        '--path' => __DIR__.'/../database/migrations',
        '--realpath' => true,
    ]);
}

$graphManager = $app->make(GraphManager::class);

if ($regenerate || table_rows('users') === 0) {
    $generation = new DataGenerationOptions(
        users: $users,
        followsPerUser: $followsPerUser,
        matchPlayers: $matchPlayers,
        playersPerMatch: $playersPerMatch,
        truncate: true,
    );

    $generator = new NetworkDataGenerator(new BulkLoader(DB::connection(), $generation->batch));

    $started = microtime(true);
    $generator->generateReferrals($generation);
    $generator->generateFollows($generation);
    $generator->generateCoPlay($generation);
    $generationSeconds = microtime(true) - $started;
} else {
    $generationSeconds = 0.0;
}

// A panel user is needed for the authenticated data endpoints.
$user = User::query()->find(1);

if (! $user instanceof User) {
    User::query()->create(['id' => 1, 'name' => 'Bench Analyst', 'email' => 'bench@example.test', 'password' => 'benchmark']);
} else {
    User::query()->whereKey(1)->update(['email' => 'bench@example.test', 'password' => 'benchmark']);
}

Auth::login(User::query()->findOrFail(1));

// ---------------------------------------------------------------------------
// Rebuilds
// ---------------------------------------------------------------------------

$graphs = [
    'referrals' => 'tree',
    'follows' => 'directed',
    'co-play' => 'shared',
];

$rebuilds = [];

foreach ($graphs as $name => $kind) {
    if (! $graphManager->has($name)) {
        continue;
    }

    memory_reset_peak_usage();
    $started = hrtime(true);
    $result = $graphManager->rebuild($name, true);
    $seconds = (hrtime(true) - $started) / 1_000_000_000;

    $rebuilds[$name] = [
        'kind' => $kind,
        'seconds' => $seconds,
        'peak_mb' => round(memory_get_peak_usage(true) / (1024 * 1024), 1),
        'nodes' => $result->nodes,
        'edges' => $result->edges,
    ];

    printf("rebuild %-10s %8.2fs %8s nodes %10s edges\n", $name, $seconds, number_format($result->nodes), number_format($result->edges));
}

// ---------------------------------------------------------------------------
// Incremental rebuild (tree only; directed and shared rebuild in full)
// ---------------------------------------------------------------------------

$incremental = null;
$changed = max(1, intdiv($users, 100));

$app->make('config')->set(
    'network-explorer.rebuild.incremental_limit',
    max(10_000, $changed + 1_000),
);

DB::table('users')
    ->whereRaw('MOD(id, 100) = 0')
    ->update(['updated_at' => now()->addMinutes(5)->toDateTimeString()]);

$changed = DB::table('users')->where('updated_at', '>', now()->addMinute())->count();

memory_reset_peak_usage();
$started = hrtime(true);
$graphManager->rebuild('referrals', false);
$incrementalSeconds = (hrtime(true) - $started) / 1_000_000_000;

$incremental = [
    'changed' => $changed,
    'percent' => $users > 0 ? round(($changed / $users) * 100, 2) : 0.0,
    'limit' => (int) $app->make('config')->get('network-explorer.rebuild.incremental_limit'),
    'graphs' => [
        'referrals' => [
            'mode' => $changed > 10_000 ? 'incremental (raised limit)' : 'incremental',
            'seconds' => $incrementalSeconds,
        ],
    ],
    'peak_mb' => round(memory_get_peak_usage(true) / (1024 * 1024), 1),
];

printf("incremental referrals %.2fs (%s users)\n", $incrementalSeconds, number_format($changed));

// ---------------------------------------------------------------------------
// Endpoints
// ---------------------------------------------------------------------------

$queries = new class
{
    public int $count = 0;
};

DB::listen(function () use ($queries): void {
    $queries->count++;
});

$network = largest_id('network_graph_networks', 'network_id', 'size', 'referrals')
    ?? (string) DB::table('network_graph_nodes')->where('graph', 'referrals')->value('network_id');

$celebrity = largest_id('network_graph_directed_nodes', 'node_id', 'in_degree', 'follows')
    ?? (string) DB::table('follows')->value('follower_id');

$sharedGroup = largest_id('network_graph_shared_groups', 'group_id', 'size', 'co-play')
    ?? (string) DB::table('match_players')->value('match_id');

$searchTerm = option($options, 'search-term') ?: substr((string) $celebrity, 0, 3);

$endpoints = [
    'overview' => '/admin/network-explorer/overview',
    'open-network' => '/admin/network-explorer/networks/'.rawurlencode((string) $network),
    'follow-overview' => '/admin/network-explorer/follows/overview',
    'ego-network' => '/admin/network-explorer/follows/people/'.rawurlencode((string) $celebrity).'/ego?hops=2',
    'shared-overview' => '/admin/network-explorer/shared/overview',
    'shared-group' => '/admin/network-explorer/shared/groups/'.rawurlencode((string) $sharedGroup),
    'search' => '/admin/network-explorer/search?q='.rawurlencode((string) $searchTerm),
];

$cache = $app->make('cache')->store();

// A production request usually finds the revision markers warm (60 s TTL)
// while the payloads have expired (300 s TTL). Flush everything, then prime
// the markers so "cold" means a payload cache miss, not a cold worker.
$prime = static function () use ($cache, $graphManager, $app): void {
    $cache->flush();

    foreach ($graphManager->names() as $name) {
        $graphManager->revision($name);
    }

    $app->make(GraphSearch::class)->revision();
};

$measured = [];

foreach ($endpoints as $name => $uri) {
    $status = 0;

    // Cold: flush every payload and revision marker before each request.
    $cold = [];
    $coldQueries = 0;
    $gzip = 0;

    for ($i = 0; $i < $iterations; $i++) {
        $prime();
        $queries->count = 0;
        $started = hrtime(true);
        $response = handle($app, $uri);
        $cold[] = (hrtime(true) - $started) / 1_000_000;
        $status = $response['status'];

        if ($i === 0) {
            $coldQueries = $queries->count;
            $gzip = Stats::gzipBytes($response['body']);
        }
    }

    // Cached: one priming request, then measure the hits.
    handle($app, $uri);
    $cached = [];

    for ($i = 0; $i < $iterations; $i++) {
        $started = hrtime(true);
        handle($app, $uri);
        $cached[] = (hrtime(true) - $started) / 1_000_000;
    }

    $measured[$name] = [
        'uri' => $uri,
        'status' => $status,
        'cold' => Stats::summarise($cold),
        'cached' => Stats::summarise($cached),
        'queries' => $coldQueries,
        'gzip_bytes' => $gzip,
    ];

    printf(
        "%-16s cold p95 %7.1fms  cached p95 %6.1fms  %2d queries  %s\n",
        $name,
        $measured[$name]['cold']['p95'],
        $measured[$name]['cached']['p95'],
        $coldQueries,
        Stats::humanBytes($gzip),
    );
}

// ---------------------------------------------------------------------------
// Report
// ---------------------------------------------------------------------------

$max = static function (callable $pick) use ($measured): float {
    $values = array_map($pick, $measured);

    return $values === [] ? 0.0 : (float) max($values);
};

$budgets = [
    [
        'name' => 'Cached endpoint p95',
        'target' => '< 100 ms',
        'observed' => round($max(static fn (array $e): float => $e['cached']['p95']), 1).' ms (worst endpoint)',
        'verdict' => $max(static fn (array $e): float => $e['cached']['p95']) < Report::BUDGET_CACHED_P95_MS ? 'pass' : '**miss**',
    ],
    [
        'name' => 'Cold endpoint p95',
        'target' => '< 1000 ms',
        'observed' => round($max(static fn (array $e): float => $e['cold']['p95']), 1).' ms (worst endpoint)',
        'verdict' => $max(static fn (array $e): float => $e['cold']['p95']) < Report::BUDGET_COLD_P95_MS ? 'pass' : '**miss**',
    ],
    [
        'name' => 'Queries per request',
        'target' => '<= 5',
        'observed' => (int) $max(static fn (array $e): float => (float) $e['queries']).' (worst endpoint)',
        'verdict' => $max(static fn (array $e): float => (float) $e['queries']) <= Report::BUDGET_QUERIES ? 'pass' : '**miss**',
    ],
    [
        'name' => 'Payload gzipped',
        'target' => '<= 300 KB',
        'observed' => Stats::humanBytes((int) $max(static fn (array $e): float => (float) $e['gzip_bytes'])).' (worst endpoint)',
        'verdict' => $max(static fn (array $e): float => (float) $e['gzip_bytes']) <= Report::BUDGET_GZIP_BYTES ? 'pass' : '**miss**',
    ],
    [
        'name' => 'Incremental rebuild (1% changed)',
        'target' => '< 5 min',
        'observed' => round($incrementalSeconds, 2).' s (referrals)',
        'verdict' => $incrementalSeconds < Report::BUDGET_INCREMENTAL_SECONDS ? 'pass' : '**miss**',
    ],
    [
        'name' => 'Full rebuild',
        'target' => '< 1 h',
        'observed' => round(max(array_map(static fn (array $r): float => $r['seconds'], $rebuilds)), 2).' s (worst graph)',
        'verdict' => max(array_map(static fn (array $r): float => $r['seconds'], $rebuilds)) < Report::BUDGET_FULL_REBUILD_SECONDS ? 'pass' : '**miss**',
    ],
];

$results = [
    'generated_at' => date('Y-m-d H:i:s T'),
    'environment' => [
        'PHP' => PHP_VERSION,
        'Database driver' => DB::connection()->getDriverName(),
        'Server version' => server_version(),
        'Database size' => database_size($app),
        'CPU cores' => (string) cpu_cores(),
        'PHP memory limit' => (string) ini_get('memory_limit'),
        'Dataset' => sprintf(
            '%s users, %s follow edges, %s match-player rows',
            number_format(table_rows('users')),
            number_format(table_rows('follows')),
            number_format(table_rows('match_players')),
        ),
        'Generation time' => $generationSeconds > 0
            ? round($generationSeconds, 1).' s'
            : (getenv('BENCH_GENERATION_SECONDS') !== false
                ? round((float) getenv('BENCH_GENERATION_SECONDS'), 1).' s'
                : 'reused existing data'),
        'Iterations per endpoint' => (string) $iterations,
    ],
    'dataset' => [
        'users' => table_rows('users'),
        'follows' => table_rows('follows'),
        'match_players' => table_rows('match_players'),
        'network_graph_nodes' => table_rows('network_graph_nodes'),
        'network_graph_edges' => table_rows('network_graph_edges'),
        'network_graph_pairs' => table_rows('network_graph_pairs'),
    ],
    'rebuilds' => $rebuilds,
    'incremental' => $incremental,
    'endpoints' => $measured,
    'budgets' => $budgets,
];

$markdown = Report::markdown($results);
$resultsPath = option($options, 'results');
$resultsPath = is_string($resultsPath) && $resultsPath !== '' ? $resultsPath : __DIR__.'/RESULTS.md';

if (! array_key_exists('no-write', $options)) {
    file_put_contents($resultsPath, $markdown);
    printf("\nWrote %s\n", $resultsPath);
}

if (! is_dir(__DIR__.'/storage')) {
    mkdir(__DIR__.'/storage', 0777, true);
}

file_put_contents(
    __DIR__.'/storage/last-run.json',
    json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
);
