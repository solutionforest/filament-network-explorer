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
        $table = $config->tables()->graphNetworks;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('graph', 64);
            $blueprint->string('network_id', 191);
            $blueprint->string('root_id', 191)->nullable();
            $blueprint->unsignedInteger('size')->default(0);
            $blueprint->unsignedInteger('max_depth')->default(0);
            $blueprint->unsignedInteger('max_direct')->default(0);
            $blueprint->unsignedInteger('max_downstream')->default(0);
            $blueprint->unsignedInteger('self_referral_count')->default(0);
            $blueprint->unsignedInteger('cycle_count')->default(0);
            $blueprint->unsignedInteger('on_entity_count')->default(0);
            $blueprint->timestamp('computed_at')->nullable();
            $blueprint->timestamps();

            $blueprint->unique(['graph', 'network_id']);
            $blueprint->index(['graph', 'size']);
            $blueprint->index('updated_at');
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->graphNetworks);
    }
};
