<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\QuickLook;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphKind;
use SolutionForest\FilamentNetworkExplorer\Support\Like;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Quick looks over the imported referral read model (`referral_stats` and
 * `referral_closure`), which has no rows in `network_graph_nodes`.
 */
final readonly class ImportedReferralLookup
{
    public function __construct(private NetworkExplorerConfig $config) {}

    /**
     * Without a prefix this lists network roots from the summary table, so it
     * never aggregates the whole closure table.
     *
     * @return list<array{id: string, metric: int}>
     */
    public function find(string $prefix, int $limit): array
    {
        if (! $this->hasTables()) {
            return [];
        }

        if ($prefix === '') {
            $roots = DB::table($this->config->tables()->referralStats)
                ->select('root_id', 'max_downstream')
                ->whereNotNull('root_id')
                ->orderByDesc('max_downstream')
                ->orderBy('root_id')
                ->limit($limit)
                ->get();

            $nodes = [];

            foreach ($roots as $root) {
                $data = Row::toArray($root);
                $nodes[] = ['id' => Row::id($data, 'root_id'), 'metric' => Row::int($data, 'max_downstream')];
            }

            return $nodes;
        }

        $query = $this->closure()
            ->select('descendant_id')
            ->distinct()
            ->orderBy('descendant_id')
            ->limit($limit);

        Like::where($query, 'descendant_id', Like::prefix($prefix));

        $ids = [];

        foreach ($query->get() as $row) {
            $ids[] = Row::id(Row::toArray($row), 'descendant_id');
        }

        $reach = $this->reach($ids);

        return array_map(static fn (string $id): array => ['id' => $id, 'metric' => $reach[$id] ?? 0], $ids);
    }

    public function focusId(string $node): ?string
    {
        if (! $this->hasTables()) {
            return null;
        }

        $row = $this->closure()->select('network_id')->where('descendant_id', $node)->orderBy('network_id')->first();
        $network = is_object($row) ? Row::id(Row::toArray($row), 'network_id') : '';

        return $network === '' ? null : $network;
    }

    public function look(string $graph, string $node, int $limit): ?QuickLook
    {
        $network = $this->focusId($node);

        if ($network === null) {
            return null;
        }

        $inNetwork = fn (): Builder => $this->closure()->where('network_id', $network);
        $depth = $inNetwork()->where('descendant_id', $node)->where('ancestor_id', '<>', $node)->max('depth');
        $parent = $inNetwork()
            ->select('ancestor_id')
            ->where('descendant_id', $node)
            ->where('ancestor_id', '<>', $node)
            ->where('depth', 1)
            ->first();

        $relations = [];

        if (is_object($parent)) {
            $relations[] = new QuickLookRelation(Row::id(Row::toArray($parent), 'ancestor_id'), 'parent');
        }

        $direct = fn (): Builder => $inNetwork()
            ->where('ancestor_id', $node)
            ->where('descendant_id', '<>', $node)
            ->where('depth', 1);

        $children = [];

        foreach ($direct()->select('descendant_id')->orderBy('descendant_id')->limit($limit)->get() as $row) {
            $children[] = Row::id(Row::toArray($row), 'descendant_id');
        }

        $reach = $this->reach([$node, ...$children], $network);

        foreach ($children as $child) {
            $relations[] = new QuickLookRelation($child, 'child', $reach[$child] ?? 0);
        }

        $directCount = $direct()->count();

        return new QuickLook(
            graph: $graph,
            kind: GraphKind::Tree->value,
            nodeId: $node,
            groupId: $network,
            stats: [
                'Depth' => is_numeric($depth) ? (int) $depth : 0,
                'Direct referrals' => $directCount,
                'Total downstream' => $reach[$node] ?? 0,
                'Self-referral' => $inNetwork()->where('ancestor_id', $node)->where('descendant_id', $node)->where('depth', '>', 0)->exists(),
            ],
            relations: $relations,
            moreRelations: max(0, $directCount - count($children)),
        );
    }

    /**
     * Downstream counts for a bounded list of nodes.
     *
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    private function reach(array $ids, ?string $network = null): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->closure()
            ->select('ancestor_id')
            ->selectRaw('COUNT(*) as aggregate')
            ->when($network !== null, static fn (Builder $query): Builder => $query->where('network_id', $network))
            ->whereIn('ancestor_id', $ids)
            ->whereColumn('ancestor_id', '!=', 'descendant_id')
            ->groupBy('ancestor_id')
            ->get();

        $reach = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);
            $reach[Row::id($data, 'ancestor_id')] = Row::int($data, 'aggregate');
        }

        return $reach;
    }

    private function hasTables(): bool
    {
        $tables = $this->config->tables();

        return $this->config->hasTable($tables->referralStats) && $this->config->hasTable($tables->referralClosure);
    }

    private function closure(): Builder
    {
        return DB::table($this->config->tables()->referralClosure);
    }
}
