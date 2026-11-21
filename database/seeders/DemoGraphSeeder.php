<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Database\Seeders;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Support\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * Minimal, deterministic demo dataset for the read-model tables.
 *
 * This is a stub: real importers should read a foreign schema and recompute the
 * read model through the SQL aggregation jobs that land in milestone 2.
 */
final class DemoGraphSeeder
{
    public function __construct(private readonly NetworkExplorerConfig $config) {}

    public function run(): void
    {
        $tables = $this->config->tables();

        DB::transaction(function () use ($tables): void {
            $this->seedEntityCluster(
                $tables->entityClusters,
                $tables->entityClusterMembers,
                $tables->entityLinks,
                $tables->entityAttributeLinks,
            );
            $this->seedReferralNetwork($tables->referralStats, $tables->referralClosure);
        });

        app(GraphRevision::class)->bump();
    }

    private function seedEntityCluster(
        string $clusters,
        string $members,
        string $links,
        string $attributeLinks,
    ): void {
        $now = now();

        DB::table($members)->where('cluster_id', 'demo-cluster-1')->delete();
        DB::table($links)->where('cluster_id', 'demo-cluster-1')->delete();

        DB::table($clusters)->updateOrInsert(['id' => 'demo-cluster-1'], [
            'id' => 'demo-cluster-1',
            'rank' => 1,
            'entity_count' => 2,
            'attribute_count' => 3,
            'shared_attribute_count' => 1,
            'duplicate_name_count' => 0,
            'severity' => 'warning',
            'computed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table($members)->insert([
            [
                'cluster_id' => 'demo-cluster-1',
                'entity_id' => 'demo-entity-a',
                'fingerprint' => 'demo-fingerprint-a',
                'model' => 'Pixel 8',
                'os' => 'android',
                'attribute_count' => 2,
                'attributes' => json_encode(['demo-user-1', 'demo-user-2'], JSON_THROW_ON_ERROR),
                'x' => 0.0,
                'y' => 0.0,
                'z' => 0.0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'cluster_id' => 'demo-cluster-1',
                'entity_id' => 'demo-entity-b',
                'fingerprint' => 'demo-fingerprint-b',
                'model' => 'iPhone 15',
                'os' => 'ios',
                'attribute_count' => 2,
                'attributes' => json_encode(['demo-user-2', 'demo-user-3'], JSON_THROW_ON_ERROR),
                'x' => 12.0,
                'y' => 0.0,
                'z' => 4.0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        DB::table($links)->insert([
            'cluster_id' => 'demo-cluster-1',
            'entity_a' => 'demo-entity-a',
            'entity_b' => 'demo-entity-b',
            'weight' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (! Schema::hasTable($attributeLinks)) {
            return;
        }

        DB::table($attributeLinks)
            ->whereIn('entity_id', ['demo-entity-a', 'demo-entity-b'])
            ->delete();

        $linksToAttributes = [
            ['entity_id' => 'demo-entity-a', 'attribute_id' => 'demo-user-1'],
            ['entity_id' => 'demo-entity-a', 'attribute_id' => 'demo-user-2'],
            ['entity_id' => 'demo-entity-b', 'attribute_id' => 'demo-user-2'],
            ['entity_id' => 'demo-entity-b', 'attribute_id' => 'demo-user-3'],
        ];

        foreach ($linksToAttributes as $row) {
            DB::table($attributeLinks)->insert([
                ...$row,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function seedReferralNetwork(string $stats, string $closure): void
    {
        if (! Schema::hasTable($stats)) {
            return;
        }

        $now = now();

        DB::table($closure)->where('network_id', 'demo-network-1')->delete();

        DB::table($stats)->updateOrInsert(['network_id' => 'demo-network-1'], [
            'network_id' => 'demo-network-1',
            'root_id' => 'demo-user-1',
            'size' => 4,
            'max_depth' => 2,
            'max_direct' => 2,
            'max_downstream' => 3,
            'self_referral_count' => 1,
            'on_entity_count' => 3,
            'computed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table($closure)->insert([
            $this->closureRow('demo-network-1', 'demo-user-1', 'demo-user-1', 0, $now),
            $this->closureRow('demo-network-1', 'demo-user-1', 'demo-user-2', 1, $now),
            $this->closureRow('demo-network-1', 'demo-user-1', 'demo-user-4', 1, $now),
            $this->closureRow('demo-network-1', 'demo-user-1', 'demo-user-3', 2, $now),
            $this->closureRow('demo-network-1', 'demo-user-2', 'demo-user-2', 0, $now),
            $this->closureRow('demo-network-1', 'demo-user-2', 'demo-user-3', 1, $now),
            $this->closureRow('demo-network-1', 'demo-user-4', 'demo-user-4', 0, $now),
            $this->closureRow('demo-network-1', 'demo-user-4', 'demo-user-4', 1, $now),
            $this->closureRow('demo-network-1', 'demo-user-3', 'demo-user-3', 0, $now),
        ]);
    }

    /**
     * @return array{network_id: string, ancestor_id: string, descendant_id: string, depth: int, created_at: Carbon, updated_at: Carbon}
     */
    private function closureRow(string $network, string $ancestor, string $descendant, int $depth, Carbon $now): array
    {
        return [
            'network_id' => $network,
            'ancestor_id' => $ancestor,
            'descendant_id' => $descendant,
            'depth' => $depth,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
