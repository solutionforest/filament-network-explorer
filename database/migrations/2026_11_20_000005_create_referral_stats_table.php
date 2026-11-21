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
        $table = $config->tables()->referralStats;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('network_id', 64)->unique();
            $blueprint->string('root_id', 64)->nullable()->index();
            $blueprint->unsignedInteger('size')->default(0)->index();
            $blueprint->unsignedInteger('max_depth')->default(0);
            $blueprint->unsignedInteger('max_direct')->default(0);
            $blueprint->unsignedInteger('max_downstream')->default(0);
            $blueprint->unsignedInteger('self_referral_count')->default(0);
            $blueprint->unsignedInteger('on_entity_count')->default(0);
            $blueprint->timestamp('computed_at')->nullable();
            $blueprint->timestamps();
            $blueprint->index('updated_at');
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->referralStats);
    }
};
