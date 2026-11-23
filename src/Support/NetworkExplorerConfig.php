<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Schema;

final class NetworkExplorerConfig
{
    /** @var array<string, true> */
    private array $existingTables = [];

    /**
     * Whether a read-model table exists.
     *
     * Only a positive answer is memoised: this is a singleton, so a cached
     * "missing" would outlive the migration in an Octane or queue worker.
     *
     * Sources probe tables on every call; without this each probe is a
     * `sqlite_master`/`information_schema` round trip and a single endpoint
     * easily doubles its query count.
     */
    public function hasTable(string $table): bool
    {
        if (isset($this->existingTables[$table])) {
            return true;
        }

        if (! Schema::hasTable($table) && ! $this->hasView($table)) {
            return false;
        }

        $this->existingTables[$table] = true;

        return true;
    }

    /**
     * Laravel's hasTable() only matches base tables. Direct mode also reads views.
     */
    private function hasView(string $table): bool
    {
        $connection = Schema::getConnection();
        $name = $connection->getTablePrefix().$table;

        if ($connection->getDriverName() === 'sqlite') {
            return $connection->select(
                "select 1 from sqlite_master where name = ? and type = 'view' limit 1",
                [$name],
            ) !== [];
        }

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }

        return $connection->select(
            "select 1 from information_schema.tables where table_schema = ? and table_name = ? and table_type = 'VIEW' limit 1",
            [$connection->getDatabaseName(), $name],
        ) !== [];
    }

    public function clientView(): bool
    {
        return $this->toBool($this->value('client_view', false), false);
    }

    public function entityMapEnabled(): bool
    {
        return $this->viewEnabled('entity_map');
    }

    public function referralExplorerEnabled(): bool
    {
        return $this->viewEnabled('referral_explorer');
    }

    public function followExplorerEnabled(): bool
    {
        $views = $this->value('views', []);

        if (! is_array($views)) {
            return false;
        }

        $enabled = $views['follow_explorer'] ?? false;

        return is_bool($enabled) ? $enabled : false;
    }

    public function sharedExplorerEnabled(): bool
    {
        $views = $this->value('views', []);

        if (! is_array($views)) {
            return false;
        }

        $enabled = $views['shared_explorer'] ?? false;

        return is_bool($enabled) ? $enabled : false;
    }

    /**
     * @return list<string>
     */
    public function graphs(): array
    {
        $graphs = $this->value('graphs', ['referrals', 'shared-attributes']);

        if (! is_array($graphs)) {
            return ['referrals', 'shared-attributes'];
        }

        $names = [];

        foreach ($graphs as $graph) {
            if (is_string($graph) && $graph !== '') {
                $names[] = $graph;
            }
        }

        return $names;
    }

    /**
     * The graph the referral explorer reads.
     */
    public function referralGraph(): string
    {
        return $this->toString($this->value('referral_graph', 'referrals'), 'referrals');
    }

    public function rebuildChunk(): int
    {
        return max(1, $this->toInt($this->value('rebuild.chunk', 1000), 1000));
    }

    public function minNetworkSize(): int
    {
        return max(1, $this->toInt($this->value('rebuild.min_network_size', 2), 2));
    }

    public function incrementalLimit(): int
    {
        return max(1, $this->toInt($this->value('rebuild.incremental_limit', 10000), 10000));
    }

    public function insightLimit(): int
    {
        return max(1, $this->toInt($this->value('insights.top', 10), 10));
    }

    public function burstWindowHours(): int
    {
        return max(1, $this->toInt($this->value('insights.burst_window_hours', 24), 24));
    }

    public function burstMinSignups(): int
    {
        return max(2, $this->toInt($this->value('insights.burst_min_signups', 3), 3));
    }

    public function sharedAttributeThreshold(): int
    {
        return $this->toInt($this->value('shared_attribute_threshold', 2), 2);
    }

    public function criticalSeverityThreshold(): int
    {
        return $this->severityThreshold('critical', 100);
    }

    public function warningSeverityThreshold(): int
    {
        return $this->severityThreshold('warning', 40);
    }

    public function maxNodesPerView(): int
    {
        return $this->toInt($this->value('max_nodes_per_view', 5000), 5000);
    }

    /**
     * The most nodes a direct-mode source reads to compute components live.
     */
    public function directMaxNodes(): int
    {
        return max(1, $this->toInt($this->value('direct.max_nodes', 20000), 20000));
    }

    /**
     * The most edges or pivot rows a direct-mode source reads per request.
     */
    public function directMaxEdges(): int
    {
        return max(1, $this->toInt($this->value('direct.max_edges', 100000), 100000));
    }

    public function cacheStore(): ?string
    {
        $store = $this->value('cache.store', null);

        return is_string($store) && $store !== '' ? $store : null;
    }

    public function cacheTtl(): int
    {
        return $this->toInt($this->value('cache.ttl', 300), 300);
    }

    public function cachePrefix(): string
    {
        return $this->toString($this->value('cache.prefix', 'network-explorer'), 'network-explorer');
    }

    public function revisionTtl(): int
    {
        return $this->toInt($this->value('cache.revision_ttl', 60), 60);
    }

    public function authorizationAbility(): ?string
    {
        $ability = $this->value('authorization.ability', null);

        return is_string($ability) && $ability !== '' ? $ability : null;
    }

    public function redactIdentifiers(): bool
    {
        return $this->toBool($this->value('client.redact_identifiers', true), true);
    }

    public function demoTatasetPath(): ?string
    {
        $path = $this->value('demo.dataset_path', null);

        return is_string($path) && $path !== '' ? $path : null;
    }

    public function tables(): ReadModelTables
    {
        $tables = $this->value('tables', []);
        $defaults = new ReadModelTables;

        if (! is_array($tables)) {
            return $defaults;
        }

        return new ReadModelTables(
            entityClusters: $this->tableName($tables, 'entity_clusters', $defaults->entityClusters),
            entityClusterMembers: $this->tableName($tables, 'entity_cluster_members', $defaults->entityClusterMembers),
            entityLinks: $this->tableName($tables, 'entity_links', $defaults->entityLinks),
            entityAttributeLinks: $this->tableName($tables, 'entity_attribute_links', $defaults->entityAttributeLinks),
            referralClosure: $this->tableName($tables, 'referral_closure', $defaults->referralClosure),
            referralStats: $this->tableName($tables, 'referral_stats', $defaults->referralStats),
            graphNodes: $this->tableName($tables, 'graph_nodes', $defaults->graphNodes),
            graphNetworks: $this->tableName($tables, 'graph_networks', $defaults->graphNetworks),
            graphMeta: $this->tableName($tables, 'graph_meta', $defaults->graphMeta),
            graphInsights: $this->tableName($tables, 'graph_insights', $defaults->graphInsights),
            graphEdges: $this->tableName($tables, 'graph_edges', $defaults->graphEdges),
            graphDirectedNodes: $this->tableName($tables, 'graph_directed_nodes', $defaults->graphDirectedNodes),
            graphCommunities: $this->tableName($tables, 'graph_communities', $defaults->graphCommunities),
            graphPairs: $this->tableName($tables, 'graph_pairs', $defaults->graphPairs),
            graphSharedNodes: $this->tableName($tables, 'graph_shared_nodes', $defaults->graphSharedNodes),
            graphSharedGroups: $this->tableName($tables, 'graph_shared_groups', $defaults->graphSharedGroups),
        );
    }

    /**
     * The `shared` graph the co-play explorer reads.
     */
    public function sharedGraph(): string
    {
        return $this->toString($this->value('shared_graph', 'co-play'), 'co-play');
    }

    public function sharedGroupMembers(): int
    {
        return max(1, $this->toInt($this->value('shared.group_members', 12), 12));
    }

    public function sharedGroupEdges(): int
    {
        return max(1, $this->toInt($this->value('shared.group_edges', 400), 400));
    }

    public function sharedMaxGroupSize(): int
    {
        return max(2, $this->toInt($this->value('shared.max_group_size', 200), 200));
    }

    public function sharedMinSquadSize(): int
    {
        return max(3, $this->toInt($this->value('shared.insights.min_squad_size', 3), 3));
    }

    public function sharedMaxSquadSize(): int
    {
        return max(3, $this->toInt($this->value('shared.insights.max_squad_size', 8), 8));
    }

    public function sharedSquadMinDensity(): float
    {
        $value = $this->value('shared.insights.squad_min_density', 0.5);

        return is_numeric($value) ? max(0.0, min(1.0, (float) $value)) : 0.5;
    }

    public function sharedSuspiciousMinShared(): int
    {
        return max(2, $this->toInt($this->value('shared.insights.suspicious_min_shared', 3), 3));
    }

    public function sharedSuspiciousMaxPartners(): int
    {
        return max(1, $this->toInt($this->value('shared.insights.suspicious_max_partners', 3), 3));
    }

    /**
     * The graph the following explorer reads.
     */
    public function followGraph(): string
    {
        return $this->toString($this->value('follow_graph', 'follows'), 'follows');
    }

    public function followEgoHops(): int
    {
        return max(1, $this->toInt($this->value('follow.ego.hops', 2), 2));
    }

    public function followEgoFanout(): int
    {
        return max(1, $this->toInt($this->value('follow.ego.fanout', 50), 50));
    }

    public function followEgoMaxNodes(): int
    {
        return max(1, $this->toInt($this->value('follow.ego.max_nodes', 1000), 1000));
    }

    /**
     * Nodes at or above this degree are included in an ego network but not
     * expanded, so a hub cannot force a million-row sort mid-request.
     */
    public function followEgoExpandMaxDegree(): int
    {
        return max(1, $this->toInt($this->value('follow.ego.expand_max_degree', 10_000), 10_000));
    }

    public function followGrowthWindowDays(): int
    {
        return max(1, $this->toInt($this->value('follow.insights.growth_window_days', 7), 7));
    }

    public function followSpamMinFollowing(): int
    {
        return max(1, $this->toInt($this->value('follow.insights.spam_min_following', 20), 20));
    }

    public function followSpamMaxFollowBackRate(): float
    {
        $value = $this->value('follow.insights.spam_max_follow_back_rate', 0.1);

        return is_numeric($value) ? max(0.0, min(1.0, (float) $value)) : 0.1;
    }

    public function followMaxRingSize(): int
    {
        return max(3, $this->toInt($this->value('follow.insights.max_ring_size', 8), 8));
    }

    public function followCommunityMembers(): int
    {
        return max(1, $this->toInt($this->value('follow.community_members', 6), 6));
    }

    private function viewEnabled(string $view): bool
    {
        $views = $this->value('views', []);

        if (! is_array($views)) {
            return true;
        }

        $enabled = $views[$view] ?? true;

        return is_bool($enabled) ? $enabled : true;
    }

    private function severityThreshold(string $band, int $default): int
    {
        $severity = $this->value('severity', []);

        if (! is_array($severity)) {
            return $default;
        }

        return $this->toInt($severity[$band] ?? $default, $default);
    }

    /**
     * @param  array<array-key, mixed>  $tables
     */
    private function tableName(array $tables, string $key, string $default): string
    {
        $value = $tables[$key] ?? $default;

        return $this->toString($value, $default);
    }

    private function value(string $key, mixed $default): mixed
    {
        return $this->repository()->get('network-explorer.'.$key, $default);
    }

    /**
     * Resolve from the current container on every call: Octane serves each
     * request from a clone of the container that created this singleton.
     */
    private function repository(): Repository
    {
        return Container::getInstance()->make('config');
    }

    private function toBool(mixed $value, bool $default): bool
    {
        return is_bool($value) ? $value : $default;
    }

    private function toInt(mixed $value, int $default): int
    {
        return is_int($value) ? $value : $default;
    }

    private function toString(mixed $value, string $default): string
    {
        return is_string($value) && $value !== '' ? $value : $default;
    }
}
