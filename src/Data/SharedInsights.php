<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * Server-computed insights for a `shared` graph.
 *
 * The values are written during a rebuild, so opening the explorer never scans
 * the pivot table or the pair list.
 */
final readonly class SharedInsights
{
    /**
     * @param  list<array{id: string, size: int, density: float, average_weight: float, members: list<string>}>  $regularSquads
     * @param  list<array{a: string, b: string, weight: int, partners_a: int, partners_b: int}>  $suspiciousPairs
     * @param  list<array{id: string, partner: string, shared: int}>  $soloAccounts
     * @param  array{count: int, rate: float, sample: list<string>}|null  $deviceOverlap
     */
    public function __construct(
        public array $regularSquads = [],
        public array $suspiciousPairs = [],
        public array $soloAccounts = [],
        public ?array $deviceOverlap = null,
        public int $totalNodes = 0,
        public int $totalPairs = 0,
        public int $totalGroups = 0,
        public int $minShared = 1,
        public ?int $windowDays = null,
        public ?string $overlapGraph = null,
        public ?string $computedAt = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $totals = is_array($data['totals'] ?? null) ? $data['totals'] : [];
        $window = $totals['window_days'] ?? null;

        return new self(
            regularSquads: self::squads($data['regular_squads'] ?? []),
            suspiciousPairs: self::pairs($data['suspicious_pairs'] ?? []),
            soloAccounts: self::solo($data['solo_accounts'] ?? []),
            deviceOverlap: self::overlap($data['device_overlap'] ?? null),
            totalNodes: self::intValue($totals['nodes'] ?? null),
            totalPairs: self::intValue($totals['pairs'] ?? null),
            totalGroups: self::intValue($totals['groups'] ?? null),
            minShared: self::intValue($totals['min_shared'] ?? null, 1),
            windowDays: is_numeric($window) ? (int) $window : null,
            overlapGraph: self::stringValue($data['overlap_graph'] ?? null) ?: null,
            computedAt: self::stringValue($data['computed_at'] ?? null) ?: null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'regular_squads' => $this->regularSquads,
            'suspicious_pairs' => $this->suspiciousPairs,
            'solo_accounts' => $this->soloAccounts,
            'totals' => [
                'nodes' => $this->totalNodes,
                'pairs' => $this->totalPairs,
                'groups' => $this->totalGroups,
                'min_shared' => $this->minShared,
                'window_days' => $this->windowDays,
            ],
        ];

        if ($this->deviceOverlap !== null) {
            $data['device_overlap'] = $this->deviceOverlap;
        }

        if ($this->overlapGraph !== null) {
            $data['overlap_graph'] = $this->overlapGraph;
        }

        if ($this->computedAt !== null) {
            $data['computed_at'] = $this->computedAt;
        }

        return $data;
    }

    /**
     * @return list<array{id: string, size: int, density: float, average_weight: float, members: list<string>}>
     */
    private static function squads(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $entries = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = self::stringValue($row['id'] ?? null);

            if ($id === '') {
                continue;
            }

            $entries[] = [
                'id' => $id,
                'size' => self::intValue($row['size'] ?? null),
                'density' => self::floatValue($row['density'] ?? null),
                'average_weight' => self::floatValue($row['average_weight'] ?? null),
                'members' => self::members($row['members'] ?? null),
            ];
        }

        return $entries;
    }

    /**
     * @return list<array{a: string, b: string, weight: int, partners_a: int, partners_b: int}>
     */
    private static function pairs(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $entries = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $a = self::stringValue($row['a'] ?? null);
            $b = self::stringValue($row['b'] ?? null);

            if ($a === '' || $b === '') {
                continue;
            }

            $entries[] = [
                'a' => $a,
                'b' => $b,
                'weight' => self::intValue($row['weight'] ?? null),
                'partners_a' => self::intValue($row['partners_a'] ?? null),
                'partners_b' => self::intValue($row['partners_b'] ?? null),
            ];
        }

        return $entries;
    }

    /**
     * @return list<array{id: string, partner: string, shared: int}>
     */
    private static function solo(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $entries = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = self::stringValue($row['id'] ?? null);
            $partner = self::stringValue($row['partner'] ?? null);

            if ($id === '' || $partner === '') {
                continue;
            }

            $entries[] = [
                'id' => $id,
                'partner' => $partner,
                'shared' => self::intValue($row['shared'] ?? null),
            ];
        }

        return $entries;
    }

    /**
     * @return array{count: int, rate: float, sample: list<string>}|null
     */
    private static function overlap(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        return [
            'count' => self::intValue($value['count'] ?? null),
            'rate' => self::floatValue($value['rate'] ?? null),
            'sample' => self::members($value['sample'] ?? null),
        ];
    }

    /**
     * @return list<string>
     */
    private static function members(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $members = [];

        foreach ($value as $member) {
            $id = self::stringValue($member);

            if ($id !== '') {
                $members[] = $id;
            }
        }

        return $members;
    }

    private static function stringValue(mixed $value): string
    {
        return is_string($value) ? $value : (is_int($value) ? (string) $value : '');
    }

    private static function intValue(mixed $value, int $default = 0): int
    {
        return is_int($value) ? $value : (is_numeric($value) ? (int) $value : $default);
    }

    private static function floatValue(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
