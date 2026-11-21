<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Support\Facades\DB;

/**
 * A live revision marker for a host table used by direct-source mode.
 *
 * The read-model revision is cached for `cache.revision_ttl` because a rebuild
 * bumps it explicitly. Direct mode has no rebuild, so it reads the table's row
 * count and the maximum of each configured column on every request instead.
 * That keeps a freshly inserted node visible immediately, at the cost of one
 * cheap aggregate per graph per endpoint.
 */
final class LiveTableRevision
{
    /**
     * @param  list<string>  $columns
     */
    public static function of(string $table, array $columns): string
    {
        $parts = [$table, (string) DB::table($table)->count()];

        foreach (array_values(array_unique(array_filter($columns))) as $column) {
            $value = DB::table($table)->max($column);
            $parts[] = $column.':'.(is_scalar($value) ? (string) $value : 'null');
        }

        return md5(implode('|', $parts));
    }
}
