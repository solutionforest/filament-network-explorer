<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\ReadModelTables;

/**
 * Composite indexes found by the 10M stress test.
 *
 * - The ego network reads a person's followers (`to_id`) ordered by
 *   `from_id`; without the third column the window query does a table lookup
 *   and sort per anchor.
 * - Referral network details page nodes by depth inside one tree.
 * - A leaf page orders networks by size and breaks ties on id.
 * - Shared group chips page members ordered by weight inside one group.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tables = $this->tables();

        $this->addIndex($tables->graphEdges, 'graph_edges_to_from', ['graph', 'to_id', 'from_id']);
        $this->addIndex($tables->graphEdges, 'graph_edges_graph_id', ['graph', 'id']);
        $this->addIndex($tables->graphPairs, 'graph_pairs_graph_id', ['graph', 'id']);
        $this->addIndex($tables->graphNodes, 'graph_nodes_network_depth', ['graph', 'network_id', 'depth', 'node_id']);
        $this->addIndex($tables->graphNetworks, 'graph_networks_size_id', ['graph', 'size', 'network_id']);
        $this->addIndex($tables->graphSharedNodes, 'graph_shared_nodes_group_weight', ['graph', 'group_id', 'shared_count', 'node_id']);
    }

    public function down(): void
    {
        $tables = $this->tables();

        $this->dropIndex($tables->graphEdges, 'graph_edges_to_from');
        $this->dropIndex($tables->graphEdges, 'graph_edges_graph_id');
        $this->dropIndex($tables->graphPairs, 'graph_pairs_graph_id');
        $this->dropIndex($tables->graphNodes, 'graph_nodes_network_depth');
        $this->dropIndex($tables->graphNetworks, 'graph_networks_size_id');
        $this->dropIndex($tables->graphSharedNodes, 'graph_shared_nodes_group_weight');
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
