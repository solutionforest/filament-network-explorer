<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Activity;

/**
 * Activity counted per year: overall totals plus the top items.
 */
final readonly class ActivityReport
{
    /**
     * @param  list<int>  $years  oldest first
     * @param  array<int, array{count: int, quantity: int, actors: int}>  $totals  keyed by year
     * @param  list<array{id: string, label: string, count: int, quantity: int, by_year: array<int, int>}>  $items
     */
    public function __construct(
        public string $activity,
        public string $title,
        public ?string $actor,
        public array $years,
        public array $totals,
        public array $items,
        public int $otherCount = 0,
    ) {}

    public function total(): int
    {
        return array_sum(array_column($this->totals, 'count'));
    }

    public function totalQuantity(): int
    {
        return array_sum(array_column($this->totals, 'quantity'));
    }

    public function isEmpty(): bool
    {
        return $this->total() === 0;
    }

    /**
     * @return array{activity: string, title: string, actor: string|null, years: list<int>, totals: array<int, array{count: int, quantity: int, actors: int}>, items: list<array{id: string, label: string, count: int, quantity: int, by_year: array<int, int>}>, other_count: int, total: int}
     */
    public function toArray(): array
    {
        return [
            'activity' => $this->activity,
            'title' => $this->title,
            'actor' => $this->actor,
            'years' => $this->years,
            'totals' => $this->totals,
            'items' => $this->items,
            'other_count' => $this->otherCount,
            'total' => $this->total(),
        ];
    }
}
