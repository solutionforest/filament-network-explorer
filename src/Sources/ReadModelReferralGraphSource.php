<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralEdge;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetworkSummary;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNode;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Generic source that reads the plugin's referral closure and stats tables.
 *
 * Depth and downstream reach are derived from the closure table, so requests
 * never walk the referral graph recursively.
 */
final class ReadModelReferralGraphSource implements ReferralGraphSource
{
    /**
     * Request-scoped memoisation for the shared-entity attribute index.
     *
     * This is instance state, not static state, so it stays safe under Octane.
     *
     * @var array<string, true>|null
     */
    private ?array $sharedEntityAttributes = null;

    public function __construct(private readonly NetworkExplorerConfig $config) {}

    public function networks(GraphScope $scope): array
    {
        $table = $this->config->tables()->referralStats;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $query = DB::table($table)
            ->orderByDesc('size')
            ->orderBy('network_id');

        if ($scope->search !== null && $scope->search !== '') {
            $query->where('network_id', 'like', '%'.$scope->search.'%');
        }

        $rows = $query
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $networks = [];

        foreach ($rows as $row) {
            $networks[] = $this->mapSummary(Row::toArray($row));
        }

        return $networks;
    }

    public function network(string $networkId, GraphScope $scope): ?ReferralNetwork
    {
        $table = $this->config->tables()->referralStats;

        if (! Schema::hasTable($table)) {
            return null;
        }

        $row = DB::table($table)->where('network_id', $networkId)->first();

        if (! is_object($row)) {
            return null;
        }

        return new ReferralNetwork(
            summary: $this->mapSummary(Row::toArray($row)),
            nodes: $this->nodes($networkId, $scope),
            edges: $this->edges($networkId, $scope),
        );
    }

    public function nodes(string $networkId, GraphScope $scope): array
    {
        $table = $this->config->tables()->referralClosure;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)->where('network_id', $networkId)->get();

        $rootId = $this->rootIdFor($networkId);

        /** @var array<string, int> $depths */
        $depths = [];

        /** @var array<string, int> $direct */
        $direct = [];

        /** @var array<string, int> $downstream */
        $downstream = [];

        /** @var array<string, true> $users */
        $users = [];

        /** @var array<string, true> $selfReferral */
        $selfReferral = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);

            $ancestor = Row::string($data, 'ancestor_id');
            $descendant = Row::string($data, 'descendant_id');
            $depth = Row::int($data, 'depth');

            if ($ancestor === '' || $descendant === '') {
                continue;
            }

            $users[$ancestor] = true;
            $users[$descendant] = true;

            if ($depth > 0 && $ancestor === $descendant) {
                $selfReferral[$ancestor] = true;

                continue;
            }

            if ($rootId !== '') {
                if ($ancestor === $rootId) {
                    $depths[$descendant] = $depth;
                }
            } elseif ($depth > 0) {
                $existing = $depths[$descendant] ?? null;
                $depths[$descendant] = $existing === null ? $depth : min($existing, $depth);
            }

            if ($depth === 1) {
                $direct[$ancestor] = ($direct[$ancestor] ?? 0) + 1;
            }

            if ($depth >= 1) {
                $downstream[$ancestor] = ($downstream[$ancestor] ?? 0) + 1;
            }
        }

        $search = $scope->search;
        $sharedEntityAttributes = $this->sharedEntityAttributes();

        $nodes = [];

        foreach (array_keys($users) as $id) {
            if ($search !== null && $search !== '' && ! str_contains($id, $search)) {
                continue;
            }

            $nodes[] = new ReferralNode(
                id: $id,
                depth: $id === $rootId ? null : ($depths[$id] ?? null),
                directReferrals: $direct[$id] ?? 0,
                downstreamReach: $downstream[$id] ?? 0,
                onSharedEntity: isset($sharedEntityAttributes[$id]),
                selfReferral: isset($selfReferral[$id]),
            );
        }

        usort($nodes, static function (ReferralNode $a, ReferralNode $b): int {
            $depthComparison = ($a->depth ?? -1) <=> ($b->depth ?? -1);

            return $depthComparison !== 0 ? $depthComparison : strcmp($a->id, $b->id);
        });

        return array_slice($nodes, max(0, $scope->offset), max(1, $scope->limit));
    }

    public function edges(string $networkId, GraphScope $scope): array
    {
        $table = $this->config->tables()->referralClosure;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->where('network_id', $networkId)
            ->where('depth', 1)
            ->whereColumn('ancestor_id', '!=', 'descendant_id')
            ->orderBy('ancestor_id')
            ->orderBy('descendant_id')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $edges = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);

            $edges[] = new ReferralEdge(
                referrerId: Row::string($data, 'ancestor_id'),
                inviteeId: Row::string($data, 'descendant_id'),
            );
        }

        return $edges;
    }

    public function leaderboards(int $limit): array
    {
        return [
            'direct' => $this->leaderboard(depthEqualsOne: true, limit: $limit),
            'downstream' => $this->leaderboard(depthEqualsOne: false, limit: $limit),
        ];
    }

    public function revision(): string
    {
        $tables = $this->config->tables();

        $parts = [
            $this->tableRevision($tables->referralStats),
            $this->tableRevision($tables->referralClosure),
        ];

        return md5(implode('|', $parts));
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function mapSummary(array $data): ReferralNetworkSummary
    {
        $rootId = Row::string($data, 'root_id');

        return new ReferralNetworkSummary(
            id: Row::string($data, 'network_id'),
            size: Row::int($data, 'size'),
            rootIds: $rootId === '' ? [] : [$rootId],
            maxDepth: Row::int($data, 'max_depth'),
            maxDirectReferrals: Row::int($data, 'max_direct'),
            maxDownstreamReach: Row::int($data, 'max_downstream'),
            selfReferralCount: Row::int($data, 'self_referral_count'),
            onEntityCount: Row::int($data, 'on_entity_count'),
        );
    }

    /**
     * @return list<array{id: string, count: int}>
     */
    private function leaderboard(bool $depthEqualsOne, int $limit): array
    {
        $table = $this->config->tables()->referralClosure;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $query = DB::table($table)->select('ancestor_id');

        $query = $depthEqualsOne
            ? $query->where('depth', 1)
            : $query->where('depth', '>=', 1);

        $rows = $query
            ->whereColumn('ancestor_id', '!=', 'descendant_id')
            ->selectRaw('COUNT(*) as aggregate')
            ->groupBy('ancestor_id')
            ->get();

        $entries = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'ancestor_id');

            if ($id === '') {
                continue;
            }

            $entries[] = [
                'id' => $id,
                'count' => Row::int($data, 'aggregate'),
            ];
        }

        usort($entries, static function (array $a, array $b): int {
            $countComparison = $b['count'] <=> $a['count'];

            return $countComparison !== 0 ? $countComparison : strcmp($a['id'], $b['id']);
        });

        return array_slice($entries, 0, max(1, $limit));
    }

    /**
     * Referral user ids that appear on an entity which shares attributes with
     * another entity. Referral users and entity attributes share the same id
     * space in the read model.
     *
     * @return array<string, true>
     */
    private function sharedEntityAttributes(): array
    {
        if ($this->sharedEntityAttributes !== null) {
            return $this->sharedEntityAttributes;
        }

        $tables = $this->config->tables();

        if (! Schema::hasTable($tables->entityLinks) || ! Schema::hasTable($tables->entityClusterMembers)) {
            return $this->sharedEntityAttributes = [];
        }

        $entityIds = [];

        foreach (DB::table($tables->entityLinks)->select('entity_a', 'entity_b')->get() as $row) {
            $data = Row::toArray($row);
            $entityA = Row::string($data, 'entity_a');
            $entityB = Row::string($data, 'entity_b');

            if ($entityA !== '') {
                $entityIds[$entityA] = true;
            }

            if ($entityB !== '') {
                $entityIds[$entityB] = true;
            }
        }

        if ($entityIds === []) {
            return $this->sharedEntityAttributes = [];
        }

        $attributes = [];

        $rows = DB::table($tables->entityClusterMembers)
            ->select('attributes')
            ->whereIn('entity_id', array_keys($entityIds))
            ->get();

        foreach ($rows as $row) {
            foreach (Row::stringList(Row::toArray($row), 'attributes') as $attribute) {
                $attributes[$attribute] = true;
            }
        }

        return $this->sharedEntityAttributes = $attributes;
    }

    private function rootIdFor(string $networkId): string
    {
        $table = $this->config->tables()->referralStats;

        if (! Schema::hasTable($table)) {
            return '';
        }

        $row = DB::table($table)->where('network_id', $networkId)->first();

        if (! is_object($row)) {
            return '';
        }

        return Row::string(Row::toArray($row), 'root_id');
    }

    private function tableRevision(string $table): string
    {
        if (! Schema::hasTable($table)) {
            return 'missing';
        }

        $max = DB::table($table)->max('updated_at');

        return is_scalar($max) ? (string) $max : 'null';
    }
}
