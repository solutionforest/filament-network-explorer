<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The few expressions that differ between the supported engines.
 *
 * MySQL 8, PostgreSQL 15+ and SQLite are supported. The expressions avoid
 * recursive CTEs on purpose: MySQL caps them at `cte_max_recursion_depth`.
 */
final class SqlDialect
{
    public function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    /**
     * A timestamp column expressed as whole seconds.
     */
    public function epoch(string $column): string
    {
        return match ($this->driver()) {
            'sqlite' => "CAST(strftime('%s', {$column}) AS INTEGER)",
            'mysql', 'mariadb' => "UNIX_TIMESTAMP({$column})",
            'pgsql' => "EXTRACT(EPOCH FROM {$column})",
            default => throw new RuntimeException('Unsupported database driver ['.$this->driver().'].'),
        };
    }

    /**
     * Whole seconds from `$older` to `$newer` (negative when reversed).
     */
    public function secondsBetween(string $newer, string $older): string
    {
        return match ($this->driver()) {
            'sqlite' => "(julianday({$newer}) - julianday({$older})) * 86400.0",
            'mysql', 'mariadb' => "TIMESTAMPDIFF(SECOND, {$older}, {$newer})",
            'pgsql' => "EXTRACT(EPOCH FROM ({$newer} - {$older}))",
            default => throw new RuntimeException('Unsupported database driver ['.$this->driver().'].'),
        };
    }

    /**
     * A 191-character string column type that matches the app's collation.
     *
     * MySQL temporary tables otherwise inherit the server default collation,
     * and comparing them with the read model's `utf8mb4_unicode_ci` columns
     * fails with "illegal mix of collations".
     */
    public function varchar(string $type = 'VARCHAR(191)'): string
    {
        if (! in_array($this->driver(), ['mysql', 'mariadb'], true)) {
            return $type;
        }

        $collation = DB::connection()->getConfig('collation');

        return is_string($collation) && $collation !== ''
            ? $type.' COLLATE '.$collation
            : $type;
    }

    /**
     * A portable `SUM(CASE WHEN ...)` for a boolean column.
     */
    public function booleanSum(string $column): string
    {
        return "SUM(CASE WHEN {$column} THEN 1 ELSE 0 END)";
    }
}
