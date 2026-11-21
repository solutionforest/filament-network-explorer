<?php

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workbench\App\Models\User;

require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/bootstrap.php';
$app = benchmark_app(benchmark_database());
$app->make(Kernel::class)->bootstrap();
Auth::login(User::query()->findOrFail(1));
$count = 0;
DB::listen(function ($q) use (&$count) {
    $count++;
    echo $count.': '.$q->sql."\n";
});
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Request::create($argv[1] ?? '/admin/network-explorer/overview', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_HOST' => 'localhost']);
$response = $kernel->handle($request);
echo 'status '.$response->getStatusCode()." queries=$count\n";
