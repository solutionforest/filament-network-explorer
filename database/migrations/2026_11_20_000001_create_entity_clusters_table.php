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
        $table = $config->tables()->entityClusters;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->string('id', 64)->primary();
            $blueprint->unsignedInteger('rank')->default(0)->index();
            $blueprint->unsignedInteger('entity_count')->default(0);
            $blueprint->unsignedInteger('attribute_count')->default(0);
            $blueprint->unsignedInteger('shared_attribute_count')->default(0);
            $blueprint->unsignedInteger('duplicate_name_count')->default(0);
            $blueprint->string('severity', 16)->default('low')->index();
            $blueprint->timestamp('computed_at')->nullable();
            $blueprint->timestamps();
            $blueprint->index('updated_at');
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->entityClusters);
    }
};
