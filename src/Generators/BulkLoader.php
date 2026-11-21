<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Generators;

use Illuminate\Database\Connection;
use Pdo\Pgsql;
use RuntimeException;
use Throwable;

/**
 * Loads generated rows with the database's native bulk path.
 *
 * Eloquent and one-row inserts are far too slow at benchmark scale, so each
 * supported engine uses its own loader:
 *
 * - PostgreSQL: `COPY ... FROM STDIN` through `Pdo\Pgsql::copyFromArray()`.
 * - MySQL/MariaDB: `LOAD DATA LOCAL INFILE`, falling back to multi-row inserts
 *   when the server or client disables local infile.
 * - SQLite: multi-row `INSERT` statements inside one transaction, with
 *   synchronous writes disabled for the duration of the load.
 *
 * Rows are positional (`list<scalar|null>`) and match the supplied columns.
 */
final class BulkLoader
{
    public function __construct(
        private readonly Connection $connection,
        private readonly int $batchSize = 2000,
        private readonly int $flushEvery = 100_000,
    ) {}

    /**
     * @param  list<string>  $columns
     * @param  iterable<int, list<bool|float|int|string|null>>  $rows
     * @return int the number of rows written
     */
    public function load(string $table, array $columns, iterable $rows, bool $ignoreDuplicates = false): int
    {
        if ($columns === []) {
            throw new RuntimeException('A bulk load needs at least one column.');
        }

        return match ($this->driver()) {
            'pgsql' => $this->loadWithCopy($table, $columns, $rows),
            'mysql', 'mariadb' => $this->loadWithLocalInfile($table, $columns, $rows),
            default => $this->loadWithInserts($table, $columns, $rows, $ignoreDuplicates),
        };
    }

    /**
     * @param  list<string>  $columns
     * @param  iterable<int, list<bool|float|int|string|null>>  $rows
     */
    private function loadWithCopy(string $table, array $columns, iterable $rows): int
    {
        $pdo = $this->connection->getPdo();

        if (! $pdo instanceof Pgsql) {
            return $this->loadWithInserts($table, $columns, $rows);
        }

        $fields = implode(',', array_map(
            fn (string $column): string => $this->connection->getQueryGrammar()->wrap($column),
            $columns,
        ));

        $written = 0;
        $sinceCommit = 0;
        $buffer = [];

        $this->connection->beginTransaction();

        try {
            foreach ($rows as $row) {
                $buffer[] = $this->postgresLine($row);

                if (count($buffer) >= $this->batchSize) {
                    $this->copyChunk($pdo, $table, $fields, $buffer);
                    $written += count($buffer);
                    $sinceCommit += count($buffer);
                    $buffer = [];
                }

                if ($sinceCommit >= $this->flushEvery) {
                    $this->connection->commit();
                    $this->connection->beginTransaction();
                    $sinceCommit = 0;
                }
            }

            if ($buffer !== []) {
                $this->copyChunk($pdo, $table, $fields, $buffer);
                $written += count($buffer);
            }

            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }

        return $written;
    }

    /**
     * @param  list<string>  $lines
     */
    private function copyChunk(Pgsql $pdo, string $table, string $fields, array $lines): void
    {
        $wrapped = $this->connection->getQueryGrammar()->wrapTable($table);

        if (! $pdo->copyFromArray($wrapped, $lines, "\t", 'NULL', $fields)) {
            throw new RuntimeException("COPY into [{$table}] failed.");
        }
    }

    /**
     * @param  list<string>  $columns
     * @param  iterable<int, list<bool|float|int|string|null>>  $rows
     */
    private function loadWithLocalInfile(string $table, array $columns, iterable $rows): int
    {
        $pdo = $this->connection->getPdo();

        try {
            $pdo->setAttribute(\PDO::MYSQL_ATTR_LOCAL_INFILE, true);
        } catch (Throwable) {
            // Not every driver exposes the attribute; the fallback covers it.
        }

        $wrappedTable = $this->connection->getQueryGrammar()->wrapTable($table);
        $wrappedColumns = implode(',', array_map(
            fn (string $column): string => $this->connection->getQueryGrammar()->wrap($column),
            $columns,
        ));

        $written = 0;
        $chunk = [];

        foreach ($rows as $row) {
            $chunk[] = $row;

            if (count($chunk) >= 200_000) {
                $written += $this->loadInfileChunk($pdo, $table, $wrappedTable, $wrappedColumns, $columns, $chunk);
                $chunk = [];
            }
        }

        if ($chunk !== []) {
            $written += $this->loadInfileChunk($pdo, $table, $wrappedTable, $wrappedColumns, $columns, $chunk);
        }

        return $written;
    }

    /**
     * @param  list<string>  $columns
     * @param  list<list<bool|float|int|string|null>>  $rows
     */
    private function loadInfileChunk(\PDO $pdo, string $table, string $wrappedTable, string $wrappedColumns, array $columns, array $rows): int
    {
        $path = tempnam(sys_get_temp_dir(), 'network-graph-');

        if ($path === false) {
            return $this->insertRows($table, $columns, $rows);
        }

        $handle = fopen($path, 'wb');

        if ($handle === false) {
            @unlink($path);

            return $this->insertRows($table, $columns, $rows);
        }

        foreach ($rows as $row) {
            fwrite($handle, $this->mysqlLine($row)."\n");
        }

        fclose($handle);

        try {
            $quotedPath = $pdo->quote($path);

            $pdo->exec(
                "LOAD DATA LOCAL INFILE {$quotedPath} INTO TABLE {$wrappedTable}
                 CHARACTER SET utf8mb4
                 FIELDS TERMINATED BY ',' ENCLOSED BY '\"' ESCAPED BY '\\\\'
                 LINES TERMINATED BY '\\n'
                 ({$wrappedColumns})",
            );

            return count($rows);
        } catch (Throwable) {
            return $this->insertRows($table, $columns, $rows);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param  list<string>  $columns
     * @param  iterable<int, list<bool|float|int|string|null>>  $rows
     */
    private function loadWithInserts(string $table, array $columns, iterable $rows, bool $ignoreDuplicates = false): int
    {
        if ($this->driver() !== 'sqlite') {
            return $this->insertRows($table, $columns, $rows, $ignoreDuplicates);
        }

        // A caller (or a test) may already hold a transaction; SQLite refuses
        // to change its journal then, so only tune a standalone connection.
        $tuned = ! $this->connection->getPdo()->inTransaction();

        if ($tuned) {
            $this->connection->statement('PRAGMA synchronous = OFF');
            $this->connection->statement('PRAGMA journal_mode = MEMORY');
        }

        $written = 0;
        $sinceCommit = 0;
        $buffer = [];

        $this->connection->beginTransaction();

        try {
            foreach ($rows as $row) {
                $buffer[] = $row;

                if (count($buffer) >= $this->batchSize) {
                    $this->insertRows($table, $columns, $buffer, $ignoreDuplicates);
                    $written += count($buffer);
                    $sinceCommit += count($buffer);
                    $buffer = [];
                }

                if ($sinceCommit >= $this->flushEvery) {
                    $this->connection->commit();
                    $this->connection->beginTransaction();
                    $sinceCommit = 0;
                }
            }

            if ($buffer !== []) {
                $this->insertRows($table, $columns, $buffer, $ignoreDuplicates);
                $written += count($buffer);
            }

            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        } finally {
            if ($tuned) {
                $this->connection->statement('PRAGMA synchronous = FULL');
                $this->connection->statement('PRAGMA journal_mode = DELETE');
            }
        }

        return $written;
    }

    /**
     * @param  list<string>  $columns
     * @param  iterable<int, list<bool|float|int|string|null>>  $rows
     */
    private function insertRows(string $table, array $columns, iterable $rows, bool $ignoreDuplicates = false): int
    {
        // SQLite allows 999 bound variables per statement; other engines are
        // higher, but this keeps every engine on the safe side.
        $perStatement = max(1, min($this->batchSize, intdiv(900, count($columns))));

        $written = 0;
        $buffer = [];

        foreach ($rows as $row) {
            $buffer[] = $this->associate($columns, $row);

            if (count($buffer) >= $perStatement) {
                $this->insertBuffer($table, $buffer, $ignoreDuplicates);
                $written += count($buffer);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            $this->insertBuffer($table, $buffer, $ignoreDuplicates);
            $written += count($buffer);
        }

        return $written;
    }

    /**
     * @param  list<array<string, bool|float|int|string|null>>  $buffer
     */
    private function insertBuffer(string $table, array $buffer, bool $ignoreDuplicates): void
    {
        if ($ignoreDuplicates) {
            $this->connection->table($table)->insertOrIgnore($buffer);

            return;
        }

        $this->connection->table($table)->insert($buffer);
    }

    /**
     * @param  list<string>  $columns
     * @param  list<bool|float|int|string|null>  $row
     * @return array<string, bool|float|int|string|null>
     */
    private function associate(array $columns, array $row): array
    {
        /** @var array<string, bool|float|int|string|null> $associated */
        $associated = [];

        foreach ($columns as $index => $column) {
            $associated[$column] = $row[$index] ?? null;
        }

        return $associated;
    }

    /**
     * @param  list<bool|float|int|string|null>  $row
     */
    private function postgresLine(array $row): string
    {
        return implode("\t", array_map(
            static fn (bool|float|int|string|null $value): string => match (true) {
                $value === null => 'NULL',
                is_bool($value) => $value ? 't' : 'f',
                default => str_replace(
                    ['\\', "\t", "\n", "\r"],
                    ['\\\\', '\\t', '\\n', '\\r'],
                    (string) $value,
                ),
            },
            $row,
        ));
    }

    /**
     * @param  list<bool|float|int|string|null>  $row
     */
    private function mysqlLine(array $row): string
    {
        return implode(',', array_map(
            static fn (bool|float|int|string|null $value): string => match (true) {
                $value === null => 'NULL',
                is_bool($value) => $value ? '1' : '0',
                default => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $value).'"',
            },
            $row,
        ));
    }

    private function driver(): string
    {
        return $this->connection->getDriverName();
    }
}
