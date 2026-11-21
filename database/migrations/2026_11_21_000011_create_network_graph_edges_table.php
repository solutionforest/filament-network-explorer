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
        $table = $config->tables()->graphEdges;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('graph', 64);
            $blueprint->string('from_id', 191);
            $blueprint->string('to_id', 191);
            $blueprint->boolean('mutual')->default(false);
            $blueprint->timestamp('occurred_at')->nullable();
            $blueprint->timestamps();

            $blueprint->unique(['graph', 'from_id', 'to_id']);
            $blueprint->index(['graph', 'from_id']);
            $blueprint->index(['graph', 'to_id']);
            $blueprint->index(['graph', 'mutual']);
            $blueprint->index(['graph', 'occurred_at']);
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->graphEdges);
    }
};
