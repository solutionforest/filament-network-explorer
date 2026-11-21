<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Data;

/**
 * Server-computed referral insights.
 *
 * The values are computed during a rebuild and cached in the read model, so
 * opening the explorer never scans the referral tables.
 */
final readonly class GraphInsights
{
    /**
     * @param  list<array{id: string, direct: int, downstream: int}>  $topReferrers
     * @param  list<array{id: string, size: int, root: string|null}>  $biggestNetworks
     * @param  list<array{id: string, count: int}>  $bursts
     * @param  array{count: int, average_seconds: float|null}|null  $signupToReferral
     */
    public function __construct(
        public array $topReferrers = [],
        public array $biggestNetworks = [],
        public array $bursts = [],
        public ?array $signupToReferral = null,
        public int $totalNodes = 0,
        public int $totalNetworks = 0,
        public int $selfReferrals = 0,
        public int $sharedEntityNodes = 0,
        public float $selfReferralRate = 0.0,
        public float $sharedEntityRate = 0.0,
        public int $burstWindowHours = 24,
        public ?string $computedAt = null,
    ) {}

    /**
     * Rebuild the value stored by the read model.
     *
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $topReferrers = [];
        $referrers = $data['top_referrers'] ?? [];

        if (is_array($referrers)) {
            foreach ($referrers as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $id = self::stringValue($entry['id'] ?? null);

                if ($id === '') {
                    continue;
                }

                $topReferrers[] = [
                    'id' => $id,
                    'direct' => self::intValue($entry['direct'] ?? null),
                    'downstream' => self::intValue($entry['downstream'] ?? null),
                ];
            }
        }

        $biggestNetworks = [];
        $networks = $data['biggest_networks'] ?? [];

        if (is_array($networks)) {
            foreach ($networks as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $id = self::stringValue($entry['id'] ?? null);

                if ($id === '') {
                    continue;
                }

                $biggestNetworks[] = [
                    'id' => $id,
                    'size' => self::intValue($entry['size'] ?? null),
                    'root' => self::stringValue($entry['root'] ?? null) ?: null,
                ];
            }
        }

        $bursts = [];
        $burstRows = $data['bursts'] ?? [];

        if (is_array($burstRows)) {
            foreach ($burstRows as $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $id = self::stringValue($entry['id'] ?? null);

                if ($id === '') {
                    continue;
                }

                $bursts[] = ['id' => $id, 'count' => self::intValue($entry['count'] ?? null)];
            }
        }

        $signup = $data['signup_to_referral'] ?? null;
        $signupToReferral = null;

        if (is_array($signup)) {
            $average = $signup['average_seconds'] ?? null;
            $signupToReferral = [
                'count' => self::intValue($signup['count'] ?? null),
                'average_seconds' => is_numeric($average) ? (float) $average : null,
            ];
        }

        $totals = is_array($data['totals'] ?? null) ? $data['totals'] : [];
        $self = is_array($data['self_referral'] ?? null) ? $data['self_referral'] : [];
        $shared = is_array($data['shared_entity'] ?? null) ? $data['shared_entity'] : [];

        return new self(
            topReferrers: $topReferrers,
            biggestNetworks: $biggestNetworks,
            bursts: $bursts,
            signupToReferral: $signupToReferral,
            totalNodes: self::intValue($totals['nodes'] ?? null),
            totalNetworks: self::intValue($totals['networks'] ?? null),
            selfReferrals: self::intValue($self['count'] ?? null),
            sharedEntityNodes: self::intValue($shared['count'] ?? null),
            selfReferralRate: self::floatValue($self['rate'] ?? null),
            sharedEntityRate: self::floatValue($shared['rate'] ?? null),
            burstWindowHours: self::intValue($data['burst_window_hours'] ?? null, 24),
            computedAt: self::stringValue($data['computed_at'] ?? null) ?: null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'top_referrers' => $this->topReferrers,
            'biggest_networks' => $this->biggestNetworks,
            'bursts' => $this->bursts,
            'burst_window_hours' => $this->burstWindowHours,
            'totals' => [
                'nodes' => $this->totalNodes,
                'networks' => $this->totalNetworks,
            ],
            'self_referral' => [
                'count' => $this->selfReferrals,
                'rate' => $this->selfReferralRate,
            ],
            'shared_entity' => [
                'count' => $this->sharedEntityNodes,
                'rate' => $this->sharedEntityRate,
            ],
        ];

        if ($this->signupToReferral !== null) {
            $data['signup_to_referral'] = $this->signupToReferral;
        }

        if ($this->computedAt !== null) {
            $data['computed_at'] = $this->computedAt;
        }

        return $data;
    }

    private static function stringValue(mixed $value): string
    {
        return is_string($value) ? $value : '';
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
