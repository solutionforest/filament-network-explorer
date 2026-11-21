<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\ReadModelTables;

/**
 * Indexes the one-million-node run needed beyond the first stress-test batch.
 *
 * - The follow overview ranks members by in-degree inside each top community;
 *   `(graph, community_id, in_degree)` lets each community's top-N scan start
 *   in rank order instead of sorting every member.
 * - A cold revision marker reads `MAX(updated_at)` on the edge table; without
 *   an index that is a full scan of the whole graph.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tables = $this->tables();

        $this->addIndex($tables->graphDirectedNodes, 'graph_directed_nodes_community_degree', ['graph', 'community_id', 'in_degree']);
        $this->addIndex($tables->graphEdges, 'graph_edges_updated_at', ['updated_at']);
    }

    public function down(): void
    {
        $tables = $this->tables();

        $this->dropIndex($tables->graphDirectedNodes, 'graph_directed_nodes_community_degree');
        $this->dropIndex($tables->graphEdges, 'graph_edges_updated_at');
    }

    private function tables(): ReadModelTables
    {
        return app(NetworkExplorerConfig::class)->tables();
    }

    /**
     * @param  list<string>  $columns
     */
    private function addIndex(string $table, string $name, array $columns): void
    {
        if (! Schema::hasTable($table) || Schema::hasIndex($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($columns, $name): void {
            $blueprint->index($columns, $name);
        });
    }

    private function dropIndex(string $table, string $name): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasIndex($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($name): void {
            $blueprint->dropIndex($name);
        });
    }
};
