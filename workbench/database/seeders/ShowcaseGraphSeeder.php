<?php

declare(strict_types=1);

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Support\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * Larger deterministic dataset for the workbench demo app, screenshots and video.
 *
 * Tests keep using the package's small DemoGraphSeeder; this one only exists so
 * the demo looks like a real investigation (dozens of groups and networks).
 */
final class ShowcaseGraphSeeder extends Seeder
{
    private const CLUSTERS = 36;

    private const NETWORKS = 12;

    private const MODELS = [
        ['Pixel 8', 'android'], ['Galaxy S24', 'android'], ['Redmi Note 13', 'android'],
        ['iPhone 15', 'ios'], ['iPhone 14', 'ios'], ['iPad Air', 'ios'], ['OnePlus 12', 'android'],
    ];

    public function __construct(private readonly NetworkExplorerConfig $config) {}

    public function run(): void
    {
        mt_srand(581);

        $tables = $this->config->tables();
        $now = now();

        DB::transaction(function () use ($tables, $now): void {
            DB::table($tables->entityAttributeLinks)->where('entity_id', 'like', 'show-%')->delete();
            DB::table($tables->entityLinks)->where('cluster_id', 'like', 'show-%')->delete();
            DB::table($tables->entityClusterMembers)->where('cluster_id', 'like', 'show-%')->delete();
            DB::table($tables->entityClusters)->where('id', 'like', 'show-%')->delete();
            DB::table($tables->referralClosure)->where('network_id', 'like', 'show-%')->delete();
            DB::table($tables->referralStats)->where('network_id', 'like', 'show-%')->delete();

            $sharedUsers = $this->seedClusters($tables->entityClusters, $tables->entityClusterMembers, $tables->entityLinks, $tables->entityAttributeLinks, $now);
            $this->seedNetworks($tables->referralStats, $tables->referralClosure, $sharedUsers, $now);
        });

        app(GraphRevision::class)->bump();
    }

    /**
     * @return list<string> attribute ids that appear on more than one entity
     */
    private function seedClusters(string $clusters, string $members, string $links, string $attributeLinks, mixed $now): array
    {
        $summaries = [];
        $sharedUsers = [];
        $pending = [];

        for ($c = 1; $c <= self::CLUSTERS; $c++) {
            $clusterId = sprintf('show-cluster-%02d', $c);
            $entityCount = $c <= 4 ? mt_rand(7, 10) : mt_rand(2, 6);
            $pool = [];
            $poolSize = $entityCount * mt_rand(3, 6);

            for ($a = 1; $a <= $poolSize; $a++) {
                $pool[] = sprintf('user-%02d%03d', $c, $a);
            }

            $entities = [];

            for ($e = 1; $e <= $entityCount; $e++) {
                $size = $c <= 2 && $e === 1 ? mt_rand(100, 140) : ($c <= 8 && $e === 1 ? mt_rand(40, 70) : mt_rand(2, 9));
                $attributes = [];
                $fromPool = $size > 9 ? mt_rand(4, 8) : $size;

                for ($i = 0; $i < $size; $i++) {
                    $attributes[] = $i < $fromPool
                        ? $pool[mt_rand(0, count($pool) - 1)]
                        : sprintf('user-%02d-%02d-%03d', $c, $e, $i);
                }

                $attributes = array_values(array_unique($attributes));
                sort($attributes);
                [$model, $os] = self::MODELS[mt_rand(0, count(self::MODELS) - 1)];

                $entities[] = [
                    'cluster_id' => $clusterId,
                    'entity_id' => sprintf('show-entity-%02d-%02d', $c, $e),
                    'fingerprint' => substr(hash('sha256', $clusterId.$e), 0, 16),
                    'model' => $model,
                    'os' => $os,
                    'attribute_count' => count($attributes),
                    'attributes' => $attributes,
                ];
            }

            $edgeRows = [];
            $counts = [];

            foreach ($entities as $i => $left) {
                foreach ($left['attributes'] as $attribute) {
                    $counts[$attribute] = ($counts[$attribute] ?? 0) + 1;
                }

                foreach (array_slice($entities, $i + 1) as $right) {
                    $weight = count(array_intersect($left['attributes'], $right['attributes']));

                    if ($weight > 0) {
                        $edgeRows[] = [
                            'cluster_id' => $clusterId,
                            'entity_a' => $left['entity_id'],
                            'entity_b' => $right['entity_id'],
                            'weight' => $weight,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }
            }

            $shared = array_keys(array_filter($counts, static fn (int $count): bool => $count > 1));
            array_push($sharedUsers, ...$shared);
            $models = array_column($entities, 'model');
            $maxAttributes = max(array_column($entities, 'attribute_count'));

            $summaries[] = [
                'id' => $clusterId,
                'entity_count' => $entityCount,
                'attribute_count' => count($counts),
                'shared_attribute_count' => count($shared),
                'duplicate_name_count' => count($models) - count(array_unique($models)),
                'severity' => $maxAttributes >= 100 ? 'critical' : ($maxAttributes >= 40 ? 'warning' : 'low'),
                'computed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
                '_score' => count($counts) * 10 + $entityCount,
            ];

            $memberRows = [];
            $attributeRows = [];

            foreach ($entities as $entity) {
                $memberRows[] = [...$entity, 'attributes' => json_encode($entity['attributes'], JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now];

                foreach ($entity['attributes'] as $attribute) {
                    $attributeRows[] = ['entity_id' => $entity['entity_id'], 'attribute_id' => $attribute, 'created_at' => $now, 'updated_at' => $now];
                }
            }

            $pending[] = [$memberRows, $edgeRows, $attributeRows];
        }

        usort($summaries, static fn (array $a, array $b): int => $b['_score'] <=> $a['_score']);

        foreach ($summaries as $rank => $summary) {
            unset($summary['_score']);
            DB::table($clusters)->insert([...$summary, 'rank' => $rank + 1]);
        }

        foreach ($pending as [$memberRows, $edgeRows, $attributeRows]) {
            DB::table($members)->insert($memberRows);

            foreach (array_chunk($edgeRows, 200) as $chunk) {
                DB::table($links)->insert($chunk);
            }

            foreach (array_chunk($attributeRows, 200) as $chunk) {
                DB::table($attributeLinks)->insert($chunk);
            }
        }

        return array_values(array_unique($sharedUsers));
    }

    /**
     * @param  list<string>  $sharedUsers
     */
    private function seedNetworks(string $stats, string $closure, array $sharedUsers, mixed $now): void
    {
        $sharedLookup = array_flip($sharedUsers);
        $borrowed = 0;

        for ($n = 1; $n <= self::NETWORKS; $n++) {
            $networkId = sprintf('show-network-%02d', $n);
            $size = $n <= 3 ? mt_rand(45, 80) : mt_rand(10, 35);
            $parents = [];
            $ids = [];

            for ($u = 0; $u < $size; $u++) {
                // Some referral users are the same people seen on shared entities.
                $ids[] = $u > 0 && mt_rand(1, 100) <= 18 && $borrowed < count($sharedUsers)
                    ? $sharedUsers[$borrowed++]
                    : sprintf('ref-%02d-%03d', $n, $u);

                if ($u > 0) {
                    // Mix early "hub" referrers with recent ones so trees are bushy but still a few levels deep.
                    $parents[$u] = mt_rand(1, 100) <= 55
                        ? mt_rand(0, min($u - 1, 4))
                        : mt_rand(max(0, $u - 8), $u - 1);
                }
            }

            $rows = [];
            $depths = [0 => 0];
            $direct = [];
            $downstream = [];
            $self = 0;

            for ($u = 0; $u < $size; $u++) {
                $rows[] = $this->closureRow($networkId, $ids[$u], $ids[$u], 0, $now);
                $ancestor = $parents[$u] ?? null;
                $depth = 1;

                if ($ancestor !== null) {
                    $depths[$u] = $depths[$ancestor] + 1;
                    $direct[$ancestor] = ($direct[$ancestor] ?? 0) + 1;
                }

                while ($ancestor !== null) {
                    $rows[] = $this->closureRow($networkId, $ids[$ancestor], $ids[$u], $depth, $now);
                    $downstream[$ancestor] = ($downstream[$ancestor] ?? 0) + 1;
                    $ancestor = $parents[$ancestor] ?? null;
                    $depth++;
                }

                if ($u > 0 && mt_rand(1, 100) <= 7) {
                    $rows[] = $this->closureRow($networkId, $ids[$u], $ids[$u], 1, $now);
                    $self++;
                }
            }

            DB::table($stats)->insert([
                'network_id' => $networkId,
                'root_id' => $ids[0],
                'size' => $size,
                'max_depth' => max($depths),
                'max_direct' => $direct === [] ? 0 : max($direct),
                'max_downstream' => $downstream === [] ? 0 : max($downstream),
                'self_referral_count' => $self,
                'on_entity_count' => count(array_filter($ids, static fn (string $id): bool => isset($sharedLookup[$id]))),
                'computed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table($closure)->insert($chunk);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function closureRow(string $network, string $ancestor, string $descendant, int $depth, mixed $now): array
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
