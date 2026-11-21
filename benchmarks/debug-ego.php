<?php

declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/schema.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;

$app = benchmark_app(benchmark_database());
$app->make(Kernel::class)->bootstrap();

$queries = [];
DB::listen(function ($query) use (&$queries): void {
    $queries[] = [$query->time, $query->sql];
});

$manager = $app->make(GraphManager::class);
$source = $manager->source('follows');
$person = (string) DB::table('network_graph_directed_nodes')->where('graph', 'follows')->orderByDesc('in_degree')->value('node_id');
$scope = new GraphScope(limit: 5000);

$started = hrtime(true);
$ego = $source->ego($person, 2, $scope);
$loadMs = (hrtime(true) - $started) / 1e6;

printf("person=%s load=%.1fms nodes=%d edges=%d queries=%d\n", $person, $loadMs, count($ego->nodes), count($ego->edges), count($queries));

usort($queries, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

foreach (array_slice($queries, 0, 8) as $query) {
    printf("%8.2fms %s\n", $query[0], substr(preg_replace('/\s+/', ' ', $query[1]) ?? '', 0, 160));
}
