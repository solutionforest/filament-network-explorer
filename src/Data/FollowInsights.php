<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * Server-computed insights for a directed graph.
 *
 * The values are written during a rebuild and read as one row at request time.
 */
final readonly class FollowInsights
{
    /**
     * @param  list<array{id: string, count: int}>  $mostFollowed
     * @param  list<array{id: string, gained: int}>  $fastestGrowing
     * @param  list<array{id: string, following: int, mutual: int, non_mutual: int, follow_back_rate: float}>  $spamLike
     * @param  list<array{size: int, members: list<string>}>  $followRings
     */
    public function __construct(
        public array $mostFollowed = [],
        public array $fastestGrowing = [],
        public array $spamLike = [],
        public array $followRings = [],
        public int $totalNodes = 0,
        public int $totalEdges = 0,
        public int $mutualEdges = 0,
        public int $totalCommunities = 0,
        public int $growthWindowDays = 7,
        public ?string $computedAt = null,
    ) {}

    public function mutualRate(): float
    {
        if ($this->totalEdges === 0) {
            return 0.0;
        }

        return round($this->mutualEdges / $this->totalEdges, 4);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $totals = is_array($data['totals'] ?? null) ? $data['totals'] : [];

        return new self(
            mostFollowed: self::counts($data['most_followed'] ?? []),
            fastestGrowing: self::growth($data['fastest_growing'] ?? []),
            spamLike: self::spamRows($data['spam_like'] ?? []),
            followRings: self::rings($data['follow_rings'] ?? []),
            totalNodes: self::intValue($totals['nodes'] ?? null),
            totalEdges: self::intValue($totals['edges'] ?? null),
            mutualEdges: self::intValue($totals['mutual_edges'] ?? null),
            totalCommunities: self::intValue($totals['communities'] ?? null),
            growthWindowDays: self::intValue($data['growth_window_days'] ?? null, 7),
            computedAt: self::stringValue($data['computed_at'] ?? null) ?: null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'most_followed' => $this->mostFollowed,
            'fastest_growing' => $this->fastestGrowing,
            'spam_like' => $this->spamLike,
            'follow_rings' => $this->followRings,
            'growth_window_days' => $this->growthWindowDays,
            'totals' => [
                'nodes' => $this->totalNodes,
                'edges' => $this->totalEdges,
                'mutual_edges' => $this->mutualEdges,
                'mutual_rate' => $this->mutualRate(),
                'communities' => $this->totalCommunities,
            ],
        ];

        if ($this->computedAt !== null) {
            $data['computed_at'] = $this->computedAt;
        }

        return $data;
    }

    /**
     * @return list<array{id: string, count: int}>
     */
    private static function counts(mixed $rows): array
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

            $entries[] = ['id' => $id, 'count' => self::intValue($row['count'] ?? null)];
        }

        return $entries;
    }

    /**
     * @return list<array{id: string, gained: int}>
     */
    private static function growth(mixed $rows): array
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

            $entries[] = ['id' => $id, 'gained' => self::intValue($row['gained'] ?? null)];
        }

        return $entries;
    }

    /**
     * @return list<array{id: string, following: int, mutual: int, non_mutual: int, follow_back_rate: float}>
     */
    private static function spamRows(mixed $rows): array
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
                'following' => self::intValue($row['following'] ?? null),
                'mutual' => self::intValue($row['mutual'] ?? null),
                'non_mutual' => self::intValue($row['non_mutual'] ?? null),
                'follow_back_rate' => self::floatValue($row['follow_back_rate'] ?? null),
            ];
        }

        return $entries;
    }

    /**
     * @return list<array{size: int, members: list<string>}>
     */
    private static function rings(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $entries = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $rawMembers = $row['members'] ?? null;

            if (! is_array($rawMembers)) {
                continue;
            }

            $members = [];

            foreach ($rawMembers as $member) {
                $id = self::stringValue($member);

                if ($id !== '') {
                    $members[] = $id;
                }
            }

            if ($members === []) {
                continue;
            }

            $entries[] = [
                'size' => self::intValue($row['size'] ?? count($members), count($members)),
                'members' => $members,
            ];
        }

        return $entries;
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
