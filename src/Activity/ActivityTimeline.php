<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Activity;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Yearly activity counts ("how many rewards were redeemed each year").
 *
 * Each year is one `occurred >= Jan 1 AND occurred < next Jan 1` range query
 * grouped by item. Range predicates keep `(occurred)`, `(item, occurred)` and
 * `(actor, occurred)` indexes usable on every engine, unlike `YEAR(column)`,
 * and the whole report is cached for the configured TTL.
 */
final class ActivityTimeline
{
    public const MAX_YEARS = 20;

    public function __construct(
        private readonly GraphManager $graphs,
        private readonly NetworkExplorerConfig $config,
        private readonly CacheRepository $cache,
    ) {}

    public function report(string $activity, int $years = 5, ?string $actor = null, int $limit = 10, ?CarbonInterface $until = null): ActivityReport
    {
        $definition = $this->graphs->activityDefinition($activity);
        $years = max(1, min(self::MAX_YEARS, $years));
        $limit = max(1, min(50, $limit));
        $last = ($until ?? Carbon::now())->year;
        $first = $last - $years + 1;
        $actor = $actor === null || trim($actor) === '' ? null : trim($actor);
        $ttl = $this->config->cacheTtl();

        if ($ttl <= 0) {
            return $this->build($definition, $first, $last, $actor, $limit);
        }

        $key = 'network-explorer:activity:'.hash('xxh128', implode("\x1f", [$definition->name, $actor ?? '*', $first, $last, $limit]));
        $cached = $this->cache->get($key);

        if ($cached instanceof ActivityReport) {
            return $cached;
        }

        $report = $this->build($definition, $first, $last, $actor, $limit);
        $this->cache->put($key, $report, $ttl);

        return $report;
    }

    private function build(ActivityDefinition $definition, int $first, int $last, ?string $actor, int $limit): ActivityReport
    {
        $years = range($first, $last);
        $totals = array_fill_keys($years, ['count' => 0, 'quantity' => 0, 'actors' => 0]);

        if ($definition->table === '' || ! $this->config->hasTable($definition->table)) {
            return new ActivityReport($definition->name, $definition->title(), $actor, $years, $totals, []);
        }

        $grammar = DB::connection()->getQueryGrammar();
        $table = $grammar->wrapTable($definition->table);
        $item = $grammar->wrap($definition->itemKey);
        $actorColumn = $grammar->wrap($definition->actorKey);
        $occurred = $grammar->wrap($definition->occurredKey);
        $quantity = $definition->quantityKey === null ? 'COUNT(*)' : 'COALESCE(SUM('.$grammar->wrap($definition->quantityKey).'), 0)';
        $where = $occurred.' >= ? AND '.$occurred.' < ?'.($actor === null ? '' : ' AND '.$actorColumn.' = ?');

        /** @var array<string, array{count: int, quantity: int, by_year: array<int, int>}> $items */
        $items = [];

        foreach ($years as $year) {
            $bindings = [sprintf('%04d-01-01 00:00:00', $year), sprintf('%04d-01-01 00:00:00', $year + 1)];

            if ($actor !== null) {
                $bindings[] = $actor;
            }

            $total = DB::selectOne(
                'SELECT COUNT(*) AS row_count, '.$quantity.' AS quantity, COUNT(DISTINCT '.$actorColumn.') AS actors FROM '.$table.' WHERE '.$where,
                $bindings,
            );

            if (is_object($total)) {
                $data = Row::toArray($total);
                $totals[$year] = ['count' => Row::int($data, 'row_count'), 'quantity' => Row::int($data, 'quantity'), 'actors' => Row::int($data, 'actors')];
            }

            if ($totals[$year]['count'] === 0) {
                continue;
            }

            $rows = DB::select(
                'SELECT '.$item.' AS item, COUNT(*) AS row_count, '.$quantity.' AS quantity FROM '.$table.' WHERE '.$where.' GROUP BY '.$item,
                $bindings,
            );

            foreach ($rows as $row) {
                if (! is_object($row)) {
                    continue;
                }

                $data = Row::toArray($row);
                $id = Row::id($data, 'item');
                $items[$id] ??= ['count' => 0, 'quantity' => 0, 'by_year' => array_fill_keys($years, 0)];
                $items[$id]['count'] += Row::int($data, 'row_count');
                $items[$id]['quantity'] += Row::int($data, 'quantity');
                $items[$id]['by_year'][$year] = Row::int($data, 'row_count');
            }
        }

        uksort($items, static fn (string $a, string $b): int => [$items[$b]['count'], $a] <=> [$items[$a]['count'], $b]);

        $top = array_slice($items, 0, $limit, true);
        $other = array_sum(array_column(array_slice($items, $limit, null, true), 'count'));
        $labels = $this->labels($definition, array_map('strval', array_keys($top)));
        $list = [];

        foreach ($top as $id => $entry) {
            $id = (string) $id;
            $list[] = ['id' => $id, 'label' => $labels[$id] ?? $id, ...$entry];
        }

        return new ActivityReport($definition->name, $definition->title(), $actor, $years, $totals, $list, $other);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function labels(ActivityDefinition $definition, array $ids): array
    {
        if ($ids === [] || $definition->labelTable === null || ! $this->config->hasTable($definition->labelTable)) {
            return [];
        }

        $labels = [];

        foreach (DB::table($definition->labelTable)->whereIn($definition->labelKey, $ids)->get([$definition->labelKey, $definition->labelColumn]) as $row) {
            $data = Row::toArray($row);
            $label = Row::string($data, $definition->labelColumn);

            if ($label !== '') {
                $labels[Row::id($data, $definition->labelKey)] = $label;
            }
        }

        return $labels;
    }
}
