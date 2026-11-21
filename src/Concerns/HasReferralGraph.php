<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphDefinition;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Convenience helpers for a model bound to a `tree` graph.
 *
 * The helpers read the aggregates written by `network-graph:rebuild`, so they
 * are cheap enough for a detail page. Call the rebuild command after changing
 * referral data.
 */
trait HasReferralGraph
{
    /**
     * The graph name this model belongs to. Override for a custom graph.
     */
    protected static function referralGraphName(): string
    {
        return 'referrals';
    }

    /**
     * The parent column as registered on the graph.
     */
    public function referralParentKey(): ?string
    {
        return $this->referralGraphDefinition()?->parentKey;
    }

    /**
     * Every model in the same referral network.
     *
     * @return Builder<*>
     */
    public function referralNetwork(): Builder
    {
        $node = $this->referralGraphNode();

        if ($node === null) {
            return static::query()->whereRaw('1 = 0');
        }

        $network = Row::string($node, 'network_id');

        if ($network === '') {
            return static::query()->whereRaw('1 = 0');
        }

        $table = $this->referralNodesTable();

        $nodes = DB::table($table)
            ->select('node_id')
            ->where('graph', static::referralGraphName())
            ->where('network_id', $network);

        return static::query()->whereIn($this->getKeyName(), $nodes);
    }

    /**
     * Everyone below this node in the referral tree, excluding the node.
     */
    public function downstreamCount(): int
    {
        $node = $this->referralGraphNode();

        return $node === null ? 0 : Row::int($node, 'downstream_count');
    }

    public function directReferralCount(): int
    {
        $node = $this->referralGraphNode();

        return $node === null ? 0 : Row::int($node, 'direct_count');
    }

    public function referralDepth(): ?int
    {
        $node = $this->referralGraphNode();

        if ($node === null) {
            return null;
        }

        $depth = $node['depth'] ?? null;

        return is_numeric($depth) ? (int) $depth : null;
    }

    public function referralRootId(): ?string
    {
        $node = $this->referralGraphNode();

        if ($node === null) {
            return null;
        }

        $root = Row::string($node, 'root_id');

        return $root === '' ? null : $root;
    }

    public function isSelfReferral(): bool
    {
        $node = $this->referralGraphNode();

        return $node !== null && Row::int($node, 'self_referral') === 1;
    }

    public function onSharedEntity(): bool
    {
        $node = $this->referralGraphNode();

        return $node !== null && Row::int($node, 'on_shared_entity') === 1;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function referralGraphNode(): ?array
    {
        $table = $this->referralNodesTable();

        if (! Schema::hasTable($table)) {
            return null;
        }

        $key = $this->getKey();

        if (! is_string($key) && ! is_int($key)) {
            return null;
        }

        $row = DB::table($table)
            ->where('graph', static::referralGraphName())
            ->where('node_id', (string) $key)
            ->first();

        return is_object($row) ? Row::toArray($row) : null;
    }

    private function referralNodesTable(): string
    {
        return app(NetworkExplorerConfig::class)->tables()->graphNodes;
    }

    private function referralGraphDefinition(): ?GraphDefinition
    {
        $manager = app(GraphManager::class);

        return $manager->has(static::referralGraphName())
            ? $manager->get(static::referralGraphName())
            : null;
    }
}
