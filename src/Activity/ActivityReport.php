<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Activity;

/**
 * One person's activity counted per item and year, busiest item first.
 */
final readonly class ActivityReport
{
    /**
     * @param  list<int>  $years  oldest first
     * @param  list<array{id: string, label: string, by_year: array<int, int>, count: int}>  $items
     */
    public function __construct(
        public string $title,
        public array $years,
        public array $items,
    ) {}

    public function yearTotal(int $year): int
    {
        return array_sum(array_map(static fn (array $item): int => $item['by_year'][$year] ?? 0, $this->items));
    }

    public function total(): int
    {
        return array_sum(array_column($this->items, 'count'));
    }

    public function isEmpty(): bool
    {
        return $this->total() === 0;
    }
}
