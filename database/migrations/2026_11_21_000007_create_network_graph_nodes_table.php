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
        $table = $config->tables()->graphNodes;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('graph', 64);
            $blueprint->string('node_id', 191);
            $blueprint->string('parent_id', 191)->nullable();
            $blueprint->string('network_id', 191)->nullable();
            $blueprint->string('root_id', 191)->nullable();
            $blueprint->unsignedInteger('depth')->nullable();
            $blueprint->unsignedInteger('direct_count')->default(0);
            $blueprint->unsignedInteger('downstream_count')->default(0);
            $blueprint->boolean('self_referral')->default(false);
            $blueprint->boolean('in_cycle')->default(false);
            $blueprint->boolean('on_shared_entity')->default(false);
            $blueprint->timestamp('occurred_at')->nullable();
            $blueprint->timestamps();

            $blueprint->unique(['graph', 'node_id']);
            $blueprint->index(['graph', 'parent_id']);
            $blueprint->index(['graph', 'network_id']);
            $blueprint->index(['graph', 'direct_count']);
            $blueprint->index(['graph', 'downstream_count']);
            $blueprint->index('updated_at');
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->graphNodes);
    }
};
