<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;

final readonly class NetworkExplorerConfig
{
    public function __construct(private Container $container) {}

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
        );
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
     * Resolve the config repository per call so Octane request-scoped config
     * clones and runtime changes are observed.
     */
    private function repository(): Repository
    {
        return $this->container->make('config');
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
