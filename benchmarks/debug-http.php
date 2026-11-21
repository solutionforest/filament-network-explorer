<?php

declare(strict_types=1);

require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/schema.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workbench\App\Models\User;

$app = benchmark_app(benchmark_database());
$app->make(Kernel::class)->bootstrap();
Auth::login(User::query()->findOrFail(1));

$kernel = $app->make(HttpKernel::class);
$queries = 0;
DB::listen(function () use (&$queries): void {
    $queries++;
});

$person = (string) DB::table('network_graph_directed_nodes')->where('graph', 'follows')->orderByDesc('in_degree')->value('node_id');
$uri = '/admin/network-explorer/follows/people/'.$person.'/ego?hops=2';

for ($i = 0; $i < 8; $i++) {
    $queries = 0;
    $request = Request::create($uri, 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_HOST' => 'localhost']);
    $started = hrtime(true);
    $response = $kernel->handle($request);
    $body = (string) $response->getContent();
    $json = json_decode($body, true);
    printf("%d: %.1fms status=%d queries=%d bytes=%d nodes=%d edges=%d\n", $i, (hrtime(true) - $started) / 1e6, $response->getStatusCode(), $queries, strlen($body), count($json['ego']['nodes'] ?? []), count($json['ego']['edges'] ?? []));
}
