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
        $table = $config->tables()->graphSharedGroups;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('graph', 64);
            $blueprint->string('group_id', 191);
            $blueprint->unsignedInteger('size')->default(0);
            $blueprint->unsignedInteger('edge_count')->default(0);
            $blueprint->unsignedInteger('total_weight')->default(0);
            $blueprint->unsignedInteger('max_weight')->default(0);
            $blueprint->timestamp('computed_at')->nullable();
            $blueprint->timestamps();

            $blueprint->unique(['graph', 'group_id']);
            $blueprint->index(['graph', 'size']);
            $blueprint->index('updated_at');
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->graphSharedGroups);
    }
};
