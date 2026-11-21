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
        $table = $config->tables()->graphMeta;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('graph', 64)->unique();
            $blueprint->string('watermark', 191)->nullable();
            $blueprint->string('max_node', 191)->nullable();
            $blueprint->unsignedInteger('node_count')->default(0);
            $blueprint->unsignedInteger('network_count')->default(0);
            $blueprint->timestamp('synced_at')->nullable();
            $blueprint->timestamps();
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->graphMeta);
    }
};
