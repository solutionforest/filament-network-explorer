<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

return new class extends Migration
{
    public function up(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);
        $table = $config->tables()->deviceClusters;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->string('id', 64)->primary();
            $blueprint->unsignedInteger('rank')->default(0)->index();
            $blueprint->unsignedInteger('device_count')->default(0);
            $blueprint->unsignedInteger('account_count')->default(0);
            $blueprint->unsignedInteger('shared_account_count')->default(0);
            $blueprint->unsignedInteger('duplicate_name_count')->default(0);
            $blueprint->string('severity', 16)->default('low')->index();
            $blueprint->timestamp('computed_at')->nullable();
            $blueprint->timestamps();
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->deviceClusters);
    }
};
