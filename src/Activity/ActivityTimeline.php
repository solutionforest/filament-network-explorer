<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Activity;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * One person's activity per year ("which rewards did they redeem each year").
 *
 * It is a single `actor = ? AND occurred >= ?` query grouped by item, with one
 * `SUM(CASE ...)` column per year, so an `(actor, occurred)` index covers it.
 */
final class ActivityTimeline
{
    public function __construct(
        private readonly NetworkExplorerConfig $config,
    ) {}

    public function report(ActivityDefinition $definition, string $actor, int $years = 5): ActivityReport
    {
        $last = Carbon::now()->year;
        $range = range($last - max(1, min(20, $years)) + 1, $last);

        if ($definition->table === '' || trim($actor) === '' || ! $this->config->hasTable($definition->table)) {
            return new ActivityReport($definition->title(), $range, []);
        }

        $grammar = DB::connection()->getQueryGrammar();
        $occurred = $grammar->wrap($definition->occurredKey);
        $columns = [$grammar->wrap($definition->itemKey).' AS item'];
        $bindings = [];

        foreach ($range as $year) {
            $columns[] = "SUM(CASE WHEN {$occurred} >= ? AND {$occurred} < ? THEN 1 ELSE 0 END) AS y{$year}";
            array_push($bindings, ...self::yearBounds($year));
        }

        $rows = DB::select(
            'SELECT '.implode(', ', $columns)
            .' FROM '.$grammar->wrapTable($definition->table)
            .' WHERE '.$grammar->wrap($definition->actorKey).' = ? AND '.$occurred.' >= ? AND '.$occurred.' < ?'
            .' GROUP BY '.$grammar->wrap($definition->itemKey),
            [...$bindings, trim($actor), self::yearBounds($range[0])[0], self::yearBounds($last)[1]],
        );

        $items = [];

        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }

            $data = Row::toArray($row);
            $byYear = [];

            foreach ($range as $year) {
                $byYear[$year] = Row::int($data, 'y'.$year);
            }

            $items[Row::id($data, 'item')] = $byYear;
        }

        uksort($items, static fn (string $a, string $b): int => [array_sum($items[$b]), $a] <=> [array_sum($items[$a]), $b]);

        $labels = $this->labels($definition, array_map('strval', array_keys($items)));
        $list = [];

        foreach ($items as $id => $byYear) {
            $id = (string) $id;
            $list[] = ['id' => $id, 'label' => $labels[$id] ?? $id, 'by_year' => $byYear, 'count' => array_sum($byYear)];
        }

        return new ActivityReport($definition->title(), $range, $list);
    }

    /**
     * @return array{string, string}
     */
    private static function yearBounds(int $year): array
    {
        return [sprintf('%04d-01-01 00:00:00', $year), sprintf('%04d-01-01 00:00:00', $year + 1)];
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
