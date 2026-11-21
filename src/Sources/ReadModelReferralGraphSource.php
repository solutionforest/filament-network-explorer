<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralEdge;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetworkSummary;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNode;
use SolutionForest\FilamentNetworkExplorer\Support\Like;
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
    private ?array $sharedAttributeIndex = null;

    /** @var array<string, true>|null */
    private ?array $linkedEntityIds = null;

    public function __construct(
        private readonly NetworkExplorerConfig $config,
        private readonly GraphRevision $revision,
    ) {}

    public function networks(GraphScope $scope): array
    {
        $table = $this->config->tables()->referralStats;

        if (! $this->config->hasTable($table)) {
            return [];
        }

        $query = DB::table($table)
            ->orderByDesc('size')
            ->orderBy('network_id');

        if ($scope->search !== null && $scope->search !== '') {
            Like::where($query, 'network_id', Like::contains($scope->search));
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

        if (! $this->config->hasTable($table)) {
            return null;
        }

        $row = DB::table($table)->where('network_id', $networkId)->first();

        if (! is_object($row)) {
            return null;
        }

        $nodes = $this->nodes($networkId, $scope);
        $nodeIds = array_map(static fn (ReferralNode $node): string => $node->id, $nodes);

        return new ReferralNetwork(
            summary: $this->mapSummary(Row::toArray($row)),
            nodes: $nodes,
            edges: $this->edgesFor($networkId, $scope, $nodeIds),
        );
    }

    public function nodes(string $networkId, GraphScope $scope): array
    {
        $table = $this->config->tables()->referralClosure;

        if (! $this->config->hasTable($table)) {
            return [];
        }

        $rootId = $this->rootIdFor($networkId);

        if ($rootId === '') {
            return $this->nodesWithoutRoot($networkId, $scope);
        }

        $query = DB::table($table)
            ->select('descendant_id', 'depth')
            ->where('network_id', $networkId)
            ->where('ancestor_id', $rootId);

        if ($scope->search !== null && $scope->search !== '') {
            Like::where($query, 'descendant_id', Like::contains($scope->search));
        }

        $rows = $query
            ->orderBy('depth')
            ->orderBy('descendant_id')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        /** @var list<string> $ids */
        $ids = [];

        /** @var array<string, int> $depths */
        $depths = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $id = Row::string($data, 'descendant_id');

            if ($id === '' || isset($depths[$id])) {
                continue;
            }

            $depths[$id] = Row::int($data, 'depth');
            $ids[] = $id;
        }

        if (($scope->search === null || $scope->search === '') && $scope->offset === 0) {
            if (! in_array($rootId, $ids, true)) {
                array_unshift($ids, $rootId);
                $depths[$rootId] = 0;
            }
        }

        return $this->buildNodes($networkId, $rootId, $ids, $depths);
    }

    public function edges(string $networkId, GraphScope $scope): array
    {
        return $this->edgesFor($networkId, $scope);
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

        return $this->revision->forGraph(
            'referrals',
            $tables->referralStats,
            $tables->referralClosure,
            $tables->entityLinks,
            $tables->entityAttributeLinks,
        );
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

        if (! $this->config->hasTable($table)) {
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
            ->orderByDesc('aggregate')
            ->orderBy('ancestor_id')
            ->limit(max(1, $limit))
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

        return $entries;
    }

    /**
     * Referral user ids (from the requested network) that appear on an entity
     * which shares attributes with another entity.
     *
     * The linked-entity attribute index is built once per request and then
     * intersected with the requested nodes, so callers only receive flags for
     * the network they are loading.
     *
     * @param  list<string>  $candidateIds
     * @return array<string, true>
     */
    private function sharedEntityAttributes(array $candidateIds): array
    {
        if ($candidateIds === []) {
            return [];
        }

        $tables = $this->config->tables();
        $entityIds = $this->linkedEntityIds();

        if ($this->config->hasTable($tables->entityAttributeLinks) && $entityIds !== []) {
            $flags = [];

            foreach (array_chunk(array_keys($entityIds), 400) as $entityChunk) {
                foreach (array_chunk($candidateIds, 400) as $attributeChunk) {
                    $rows = DB::table($tables->entityAttributeLinks)
                        ->select('attribute_id')
                        ->whereIn('entity_id', $entityChunk)
                        ->whereIn('attribute_id', $attributeChunk)
                        ->distinct()
                        ->get();

                    foreach ($rows as $row) {
                        $attribute = Row::string(Row::toArray($row), 'attribute_id');

                        if ($attribute !== '') {
                            $flags[$attribute] = true;
                        }
                    }
                }
            }

            return $flags;
        }

        if ($this->sharedAttributeIndex === null) {
            $this->sharedAttributeIndex = $this->loadSharedAttributeIndex();
        }

        $flags = [];

        foreach ($candidateIds as $id) {
            if (isset($this->sharedAttributeIndex[$id])) {
                $flags[$id] = true;
            }
        }

        return $flags;
    }

    /**
     * Entity ids that participate in a shared-attribute link.
     *
     * @return array<string, true>
     */
    private function linkedEntityIds(): array
    {
        if ($this->linkedEntityIds !== null) {
            return $this->linkedEntityIds;
        }

        $table = $this->config->tables()->entityLinks;

        if (! $this->config->hasTable($table)) {
            return $this->linkedEntityIds = [];
        }

        $entityIds = [];

        foreach (DB::table($table)->select('entity_a', 'entity_b')->get() as $row) {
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

        return $this->linkedEntityIds = $entityIds;
    }

    /**
     * @return array<string, true>
     */
    private function loadSharedAttributeIndex(): array
    {
        $tables = $this->config->tables();

        if (! $this->config->hasTable($tables->entityLinks) || ! $this->config->hasTable($tables->entityClusterMembers)) {
            return [];
        }

        $entityIds = $this->linkedEntityIds();

        if ($entityIds === []) {
            return [];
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

        return $attributes;
    }

    /**
     * Fallback for networks without a recorded root: list distinct nodes with
     * unknown depth and apply the same node limit in SQL.
     *
     * @return list<ReferralNode>
     */
    private function nodesWithoutRoot(string $networkId, GraphScope $scope): array
    {
        $table = $this->config->tables()->referralClosure;

        $query = DB::table($table)
            ->select('descendant_id')
            ->distinct()
            ->where('network_id', $networkId);

        if ($scope->search !== null && $scope->search !== '') {
            Like::where($query, 'descendant_id', Like::contains($scope->search));
        }

        $rows = $query
            ->orderBy('descendant_id')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $ids = [];
        $depths = [];

        foreach ($rows as $row) {
            $id = Row::string(Row::toArray($row), 'descendant_id');

            if ($id !== '') {
                $ids[] = $id;
                $depths[$id] = 0;
            }
        }

        return $this->buildNodes($networkId, '', $ids, $depths);
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, int>  $depths
     * @return list<ReferralNode>
     */
    private function buildNodes(string $networkId, string $rootId, array $ids, array $depths): array
    {
        if ($ids === []) {
            return [];
        }

        $stats = $this->nodeStats($networkId, $ids);
        $sharedEntityAttributes = $this->sharedEntityAttributes($ids);

        $nodes = [];

        foreach ($ids as $id) {
            $nodes[] = new ReferralNode(
                id: $id,
                depth: $id === $rootId ? null : ($depths[$id] ?? null),
                directReferrals: $stats['direct'][$id] ?? 0,
                downstreamReach: $stats['downstream'][$id] ?? 0,
                onSharedEntity: isset($sharedEntityAttributes[$id]),
                selfReferral: isset($stats['self'][$id]),
            );
        }

        return $nodes;
    }

    /**
     * @param  list<string>  $ids
     * @return array{direct: array<string, int>, downstream: array<string, int>, self: array<string, true>}
     */
    private function nodeStats(string $networkId, array $ids): array
    {
        $table = $this->config->tables()->referralClosure;

        $direct = [];
        $downstream = [];
        $self = [];

        if ($ids === []) {
            return ['direct' => $direct, 'downstream' => $downstream, 'self' => $self];
        }

        foreach (array_chunk($ids, 400) as $idChunk) {
            $rows = DB::table($table)
                ->select('ancestor_id')
                ->selectRaw('SUM(CASE WHEN depth = 1 THEN 1 ELSE 0 END) as direct_count')
                ->selectRaw('SUM(CASE WHEN depth >= 1 THEN 1 ELSE 0 END) as downstream_count')
                ->where('network_id', $networkId)
                ->whereIn('ancestor_id', $idChunk)
                ->whereColumn('ancestor_id', '!=', 'descendant_id')
                ->groupBy('ancestor_id')
                ->get();

            foreach ($rows as $row) {
                $data = Row::toArray($row);
                $id = Row::string($data, 'ancestor_id');

                if ($id === '') {
                    continue;
                }

                $direct[$id] = Row::int($data, 'direct_count');
                $downstream[$id] = Row::int($data, 'downstream_count');
            }

            $selfRows = DB::table($table)
                ->select('ancestor_id')
                ->where('network_id', $networkId)
                ->whereIn('ancestor_id', $idChunk)
                ->whereColumn('ancestor_id', 'descendant_id')
                ->where('depth', '>', 0)
                ->distinct()
                ->get();

            foreach ($selfRows as $row) {
                $id = Row::string(Row::toArray($row), 'ancestor_id');

                if ($id !== '') {
                    $self[$id] = true;
                }
            }
        }

        return ['direct' => $direct, 'downstream' => $downstream, 'self' => $self];
    }

    /**
     * @param  list<string>|null  $allowedIds
     * @return list<ReferralEdge>
     */
    private function edgesFor(string $networkId, GraphScope $scope, ?array $allowedIds = null): array
    {
        $table = $this->config->tables()->referralClosure;

        if (! $this->config->hasTable($table) || $allowedIds === []) {
            return [];
        }

        $query = DB::table($table)
            ->where('network_id', $networkId)
            ->where('depth', 1)
            ->whereColumn('ancestor_id', '!=', 'descendant_id');

        if ($allowedIds !== null) {
            $query
                ->whereIn('ancestor_id', $allowedIds)
                ->whereIn('descendant_id', $allowedIds);
        }

        $rows = $query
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

    private function rootIdFor(string $networkId): string
    {
        $table = $this->config->tables()->referralStats;

        if (! $this->config->hasTable($table)) {
            return '';
        }

        $row = DB::table($table)->where('network_id', $networkId)->first();

        if (! is_object($row)) {
            return '';
        }

        return Row::string(Row::toArray($row), 'root_id');
    }
}
