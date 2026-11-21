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
        $table = $config->tables()->referralClosure;

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('network_id', 64)->index();
            $blueprint->string('ancestor_id', 64)->index();
            $blueprint->string('descendant_id', 64)->index();
            $blueprint->unsignedInteger('depth')->default(0);
            $blueprint->timestamps();
            $blueprint->index('updated_at');

            $blueprint->unique(['network_id', 'ancestor_id', 'descendant_id', 'depth'], 'referral_closure_path_unique');
        });
    }

    public function down(): void
    {
        /** @var NetworkExplorerConfig $config */
        $config = app(NetworkExplorerConfig::class);

        Schema::dropIfExists($config->tables()->referralClosure);
    }
};
