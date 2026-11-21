<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

/**
 * Defensive accessors for database rows returned as generic objects.
 *
 * Keeping the coercion here means the read-model sources never trust driver
 * return types and stay PHPStan level 10 clean.
 */
final class Row
{
    /**
     * @return array<array-key, mixed>
     */
    public static function toArray(object $row): array
    {
        return get_object_vars($row);
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    public static function int(array $row, string $key, int $default = 0): int
    {
        $value = $row[$key] ?? null;

        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    public static function float(array $row, string $key): ?float
    {
        $value = $row[$key] ?? null;

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    public static function string(array $row, string $key, string $default = ''): string
    {
        $value = $row[$key] ?? null;

        return is_string($value) ? $value : $default;
    }

    /**
     * An identifier column that may come back as an integer or a string.
     *
     * @param  array<array-key, mixed>  $row
     */
    public static function id(array $row, string $key): string
    {
        $value = $row[$key] ?? null;

        return is_string($value) || is_int($value) ? (string) $value : '';
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return list<string>
     */
    public static function stringList(array $row, string $key): array
    {
        $value = $row[$key] ?? null;

        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (! is_array($value)) {
            return [];
        }

        $result = [];

        foreach ($value as $item) {
            if (is_string($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }
}
