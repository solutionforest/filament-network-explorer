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
        $table = $config->tables()->graphDirectedNodes;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('graph', 64);
            $blueprint->string('node_id', 191);
            $blueprint->unsignedInteger('in_degree')->default(0);
            $blueprint->unsignedInteger('out_degree')->default(0);
            $blueprint->unsignedInteger('mutual_count')->default(0);
            $blueprint->string('community_id', 191)->nullable();
            $blueprint->timestamp('occurred_at')->nullable();
            $blueprint->timestamps();

            $blueprint->unique(['graph', 'node_id']);
            $blueprint->index(['graph', 'in_degree']);
            $blueprint->index(['graph', 'out_degree']);
            $blueprint->index(['graph', 'community_id']);
            $blueprint->index('updated_at');
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->graphDirectedNodes);
    }
};
