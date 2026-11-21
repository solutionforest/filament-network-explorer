<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Support\Facades\DB;

/**
 * Clears one graph's rows from a shared read-model table.
 *
 * A plain `DELETE ... WHERE graph = ?` on millions of rows is slow on MySQL
 * (a random primary-key lookup per secondary-index entry) and holds one huge
 * undo log. The sweeper deletes predictable batches in primary-key order, and
 * truncates when the table holds no other graph.
 */
final class GraphTableSweeper
{
    private const BATCH = 20_000;

    public function clear(string $table, string $graph): void
    {
        if (! DB::getSchemaBuilder()->hasTable($table)) {
            return;
        }

        if (! DB::table($table)->where('graph', '<>', $graph)->exists()) {
            DB::table($table)->truncate();

            return;
        }

        do {
            $ids = DB::table($table)
                ->where('graph', $graph)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->pluck('id');

            if ($ids->isEmpty()) {
                return;
            }

            DB::table($table)->whereIn('id', $ids->all())->delete();
        } while ($ids->count() === self::BATCH);
    }
}
