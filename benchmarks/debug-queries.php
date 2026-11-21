<?php
declare(strict_types=1);
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
require_once __DIR__.'/../vendor/autoload.php';
require_once __DIR__.'/bootstrap.php';
$app = benchmark_app(benchmark_database());
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Auth::login(Workbench\App\Models\User::query()->findOrFail(1));
$count = 0;
DB::listen(function ($q) use (&$count) { $count++; echo $count.': '.$q->sql."\n"; });
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::create($argv[1] ?? '/admin/network-explorer/overview', 'GET', [], [], [], ['HTTP_ACCEPT'=>'application/json','HTTP_HOST'=>'localhost']);
$response = $kernel->handle($request);
echo "status ".$response->getStatusCode()." queries=$count\n";
