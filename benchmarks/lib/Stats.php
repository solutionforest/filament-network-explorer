<?php

declare(strict_types=1);

namespace Benchmarks;

/**
 * Latency summarisation helpers.
 */
final class Stats
{
    /**
     * @param  list<float>  $samples  milliseconds
     * @return array{count: int, min: float, p50: float, p95: float, p99: float, max: float, mean: float}
     */
    public static function summarise(array $samples): array
    {
        if ($samples === []) {
            return ['count' => 0, 'min' => 0.0, 'p50' => 0.0, 'p95' => 0.0, 'p99' => 0.0, 'max' => 0.0, 'mean' => 0.0];
        }

        sort($samples);
        $count = count($samples);

        return [
            'count' => $count,
            'min' => round($samples[0], 2),
            'p50' => round(self::percentile($samples, 0.50), 2),
            'p95' => round(self::percentile($samples, 0.95), 2),
            'p99' => round(self::percentile($samples, 0.99), 2),
            'max' => round($samples[$count - 1], 2),
            'mean' => round(array_sum($samples) / $count, 2),
        ];
    }

    /**
     * @param  list<float>  $sorted
     */
    public static function percentile(array $sorted, float $percentile): float
    {
        $count = count($sorted);

        if ($count === 1) {
            return $sorted[0];
        }

        $index = (int) ceil($percentile * $count) - 1;
        $index = max(0, min($count - 1, $index));

        return $sorted[$index];
    }

    public static function gzipBytes(string $payload): int
    {
        $compressed = gzencode($payload, 6);

        return $compressed === false ? strlen($payload) : strlen($compressed);
    }

    public static function humanBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return round($bytes / (1024 * 1024), 2).' MB';
        }

        if ($bytes >= 1024) {
            return round($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }
}
