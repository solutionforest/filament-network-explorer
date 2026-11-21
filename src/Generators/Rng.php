<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Generators;

/**
 * A small deterministic xorshift32 generator.
 *
 * The benchmark dataset needs hundreds of millions of random draws; `mt_rand`
 * is fast, but a tiny local generator keeps the shapes reproducible across PHP
 * builds and avoids touching global state (`mt_srand`) that a host app owns.
 */
final class Rng
{
    private int $state;

    public function __construct(int $seed)
    {
        // Zero is a fixed point of xorshift, so fold it away.
        $this->state = ($seed & 0x7FFFFFFF) === 0 ? 0x1F123BB5 : $seed & 0x7FFFFFFF;
    }

    /**
     * The next unsigned 31-bit integer.
     */
    public function next(): int
    {
        $state = $this->state;
        $state ^= ($state << 13) & 0x7FFFFFFF;
        $state ^= $state >> 17;
        $state ^= ($state << 5) & 0x7FFFFFFF;

        $this->state = $state & 0x7FFFFFFF;

        return $this->state;
    }

    /**
     * An integer in the inclusive range `$min`..`$max`.
     */
    public function between(int $min, int $max): int
    {
        if ($max <= $min) {
            return $min;
        }

        return $min + $this->next() % (($max - $min) + 1);
    }

    /**
     * True with probability `$probability` (0..1).
     */
    public function chance(float $probability): bool
    {
        if ($probability <= 0.0) {
            return false;
        }

        if ($probability >= 1.0) {
            return true;
        }

        return $this->next() / 0x7FFFFFFF < $probability;
    }

    /**
     * A float in the half-open range 0..1.
     */
    public function fraction(): float
    {
        return $this->next() / 0x7FFFFFFF;
    }
}
