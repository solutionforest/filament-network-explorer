<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * The tree count roll-up reads one depth level at a time; `(graph, depth)`
 * keeps each level an index range instead of a scan of the whole graph.
 */
return new class extends Migration
{
    private const INDEX = 'graph_nodes_graph_depth';

    public function up(): void
    {
        $table = app(NetworkExplorerConfig::class)->tables()->graphNodes;

        if (! Schema::hasTable($table) || Schema::hasIndex($table, self::INDEX)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->index(['graph', 'depth'], self::INDEX);
        });
    }

    public function down(): void
    {
        $table = app(NetworkExplorerConfig::class)->tables()->graphNodes;

        if (! Schema::hasTable($table) || ! Schema::hasIndex($table, self::INDEX)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->dropIndex(self::INDEX);
        });
    }
};
