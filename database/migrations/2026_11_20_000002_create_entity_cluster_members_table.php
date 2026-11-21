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

        if (Schema::hasTable($tables->entityClusterMembers)) {
            return;
        }

        Schema::create($tables->entityClusterMembers, function (Blueprint $blueprint) use ($tables): void {
            $blueprint->id();
            $blueprint->string('cluster_id', 64)->index();
            $blueprint->string('entity_id', 64);
            $blueprint->string('fingerprint', 128)->nullable()->index();
            $blueprint->string('model', 191)->nullable();
            $blueprint->string('os', 16)->nullable();
            $blueprint->unsignedInteger('attribute_count')->default(0);
            $blueprint->json('attributes')->nullable();
            $blueprint->float('x')->nullable();
            $blueprint->float('y')->nullable();
            $blueprint->float('z')->nullable();
            $blueprint->timestamps();
            $blueprint->index('updated_at');

            $blueprint->unique(['cluster_id', 'entity_id']);
            $blueprint->foreign('cluster_id')
                ->references('id')
                ->on($tables->entityClusters)
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->entityClusterMembers);
    }
};
