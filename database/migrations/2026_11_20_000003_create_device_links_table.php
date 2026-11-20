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
        $tables = $config->tables();

        if (Schema::hasTable($tables->deviceLinks)) {
            return;
        }

        Schema::create($tables->deviceLinks, function (Blueprint $blueprint) use ($tables): void {
            $blueprint->id();
            $blueprint->string('cluster_id', 64)->index();
            $blueprint->string('device_a', 64)->index();
            $blueprint->string('device_b', 64)->index();
            $blueprint->unsignedInteger('weight')->default(0);
            $blueprint->timestamps();

            $blueprint->unique(['cluster_id', 'device_a', 'device_b']);
            $blueprint->foreign('cluster_id')
                ->references('id')
                ->on($tables->deviceClusters)
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->deviceLinks);
    }
};
