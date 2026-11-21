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
        $table = $config->tables()->graphPairs;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('graph', 64);
            $blueprint->string('node_a', 191);
            $blueprint->string('node_b', 191);
            $blueprint->unsignedInteger('weight')->default(1);
            $blueprint->timestamps();

            $blueprint->unique(['graph', 'node_a', 'node_b']);
            $blueprint->index(['graph', 'node_a']);
            $blueprint->index(['graph', 'node_b']);
            $blueprint->index(['graph', 'weight']);
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->graphPairs);
    }
};
