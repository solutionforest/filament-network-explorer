<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Generators;

use Illuminate\Database\Connection;
use RuntimeException;
use Throwable;

/**
 * Loads generated rows with multi-row inserts in large transactions.
 *
 * On SQLite, synchronous writes are turned off for the duration of the load.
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

        return $this->loadWithInserts($table, $columns, $rows, $ignoreDuplicates);
    }

    /**
     * @param  list<string>  $columns
     * @param  iterable<int, list<bool|float|int|string|null>>  $rows
     */
    private function loadWithInserts(string $table, array $columns, iterable $rows, bool $ignoreDuplicates = false): int
    {
        // A caller (or a test) may already hold a transaction; SQLite refuses
        // to change its journal then, so only tune a standalone connection.
        $tuned = $this->connection->getDriverName() === 'sqlite' && ! $this->connection->getPdo()->inTransaction();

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
}
