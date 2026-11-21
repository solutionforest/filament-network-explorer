<?php

declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/schema.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;

$app = benchmark_app(benchmark_database());
$app->make(Kernel::class)->bootstrap();

$queries = [];
DB::listen(function ($query) use (&$queries): void {
    $queries[] = [$query->time, $query->sql];
});

$manager = $app->make(GraphManager::class);
$graph = $argv[1] ?? 'follows';

$started = hrtime(true);
$result = $manager->rebuild($graph, true);
$seconds = (hrtime(true) - $started) / 1e9;

$total = array_sum(array_map(static fn (array $q): float => $q[0], $queries));
printf("graph=%s rebuild=%.2fs queries=%d query_time=%.0fms nodes=%d edges=%d\n", $graph, $seconds, count($queries), $total, $result->nodes, $result->edges);

usort($queries, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

$groups = [];

foreach ($queries as $query) {
    $sql = preg_replace('/\s+/', ' ', $query[1]) ?? '';
    $key = substr($sql, 0, 90);
    $groups[$key] ??= [0, 0.0];
    $groups[$key][0]++;
    $groups[$key][1] += $query[0];
}

uasort($groups, static fn (array $a, array $b): int => $b[1] <=> $a[1]);

foreach (array_slice($groups, 0, 8, true) as $key => $info) {
    printf("%5d x %8.0fms  %s\n", $info[0], $info[1], $key);
}
