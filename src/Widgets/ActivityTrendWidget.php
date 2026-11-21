<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Widgets;

use Filament\Widgets\ChartWidget;
use SolutionForest\FilamentNetworkExplorer\Activity\ActivityReport;
use SolutionForest\FilamentNetworkExplorer\Facades\NetworkGraph;

/**
 * Stacked yearly bar chart of an activity's top items.
 *
 * ```php
 * ActivityTrendWidget::make(['activity' => 'reward-redemptions', 'years' => 5])
 * ```
 */
class ActivityTrendWidget extends ChartWidget
{
    private const PALETTE = ['#6366f1', '#22c55e', '#f59e0b', '#ef4444', '#06b6d4', '#a855f7', '#94a3b8'];

    protected static bool $isDiscovered = false;

    protected ?string $maxHeight = '320px';

    public ?string $activity = null;

    public int $years = 5;

    public int $series = 6;

    public function getHeading(): string
    {
        $report = $this->report();

        return $report === null ? 'Activity per year' : $report->title.' per year';
    }

    public function getDescription(): ?string
    {
        $report = $this->report();

        return $report === null ? 'No activity registered.' : number_format($report->total()).' in the last '.count($report->years).' years';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array{labels: list<string>, datasets: list<array{label: string, data: list<int>, backgroundColor: string, stack: string}>}
     */
    protected function getData(): array
    {
        $report = $this->report();

        if ($report === null) {
            return ['labels' => [], 'datasets' => []];
        }

        $labels = array_map('strval', $report->years);
        $series = max(1, min(count(self::PALETTE) - 1, $this->series));
        $datasets = [];
        $shown = array_fill_keys($report->years, 0);

        foreach (array_slice($report->items, 0, $series) as $index => $item) {
            $data = [];

            foreach ($report->years as $year) {
                $count = $item['by_year'][$year] ?? 0;
                $shown[$year] += $count;
                $data[] = $count;
            }

            $datasets[] = ['label' => $item['label'], 'data' => $data, 'backgroundColor' => self::PALETTE[$index], 'stack' => 'items'];
        }

        $other = [];

        foreach ($report->years as $year) {
            $other[] = max(0, $report->totals[$year]['count'] - $shown[$year]);
        }

        if (array_sum($other) > 0) {
            $datasets[] = ['label' => 'Other', 'data' => $other, 'backgroundColor' => self::PALETTE[count(self::PALETTE) - 1], 'stack' => 'items'];
        }

        return ['labels' => $labels, 'datasets' => $datasets];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'responsive' => true,
            'scales' => [
                'x' => ['stacked' => true],
                'y' => ['stacked' => true, 'beginAtZero' => true, 'ticks' => ['precision' => 0]],
            ],
        ];
    }

    private function report(): ?ActivityReport
    {
        $activity = $this->activity ?? (NetworkGraph::activities()[0]->name ?? null);

        if ($activity === null || ! NetworkGraph::hasActivity($activity)) {
            return null;
        }

        return NetworkGraph::activityReport($activity, $this->years, null, 50);
    }
}
