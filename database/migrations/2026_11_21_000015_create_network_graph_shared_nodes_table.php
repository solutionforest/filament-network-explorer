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
        $table = $config->tables()->graphSharedNodes;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('graph', 64);
            $blueprint->string('node_id', 191);
            $blueprint->unsignedInteger('shared_count')->default(0);
            $blueprint->unsignedInteger('partner_count')->default(0);
            $blueprint->unsignedInteger('repeat_partner_count')->default(0);
            $blueprint->string('group_id', 191)->nullable();
            $blueprint->timestamps();

            $blueprint->unique(['graph', 'node_id']);
            $blueprint->index(['graph', 'shared_count']);
            $blueprint->index(['graph', 'partner_count']);
            $blueprint->index(['graph', 'group_id']);
            $blueprint->index('updated_at');
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->graphSharedNodes);
    }
};
