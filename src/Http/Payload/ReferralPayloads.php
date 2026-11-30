<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Payload;

use SolutionForest\FilamentNetworkExplorer\Contracts\GraphInsightSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\Coordinates;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetworkSummary;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNode;

/**
 * JSON for the referral explorer.
 */
final readonly class ReferralPayloads extends Payloads
{
    /**
     * Insight entry keys that carry a raw entity id besides `id`.
     */
    private const PERSONAL_KEYS = ['root', 'root_id', 'node_id', 'entity_id', 'parent_id', 'referrer_id'];

    /**
     * The `referral` block of the overview.
     *
     * @return array<string, mixed>
     */
    public function overview(GraphScope $scope, bool $redact, bool $include): array
    {
        $networks = [];
        $users = 0;

        foreach ($include ? $this->referrals()->networks($scope) : [] as $network) {
            $networks[] = $this->referralSummary($network, $redact);
            $users += $network->size;
        }

        $data = [
            'networks' => $networks,
            'leaderboards' => $include ? $this->leaderboards($redact) : ['direct' => [], 'downstream' => []],
            'totals' => ['networks' => count($networks), 'users' => $users],
        ];

        $insights = $include ? $this->insights($redact) : null;

        if ($insights !== null) {
            $data['insights'] = $insights;
        }

        return $data;
    }

    public function revision(): string
    {
        return $this->referrals()->revision();
    }

    public function network(string $networkId, GraphScope $scope, bool $redact): ?GraphPayload
    {
        $network = $this->referrals()->network($networkId, $scope);

        if (! $network instanceof ReferralNetwork) {
            return null;
        }

        $indexes = [];
        $nodes = [];

        foreach ($network->nodes as $index => $node) {
            $indexes[$node->id] = $index;
            $nodes[] = $this->referralNode($node, $redact);
        }

        $edges = [];

        foreach ($network->edges as $edge) {
            $from = $indexes[$edge->referrerId] ?? null;
            $to = $indexes[$edge->inviteeId] ?? null;

            if ($from === null || $to === null) {
                continue;
            }

            $edges[] = [$from, $to];
        }

        $data = [
            'summary' => $this->referralSummary($network->summary, $redact),
            'nodes' => $nodes,
            'edges' => $edges,
        ];

        return $this->payload($data, $redact, $this->referrals()->revision());
    }

    /**
     * @return array<string, mixed>
     */
    private function referralNode(ReferralNode $node, bool $redact): array
    {
        $data = [
            'id' => $this->displayId($node->id, $redact),
        ];

        if ($node->depth !== null) {
            $data['depth'] = $node->depth;
        }

        if ($node->directReferrals > 0) {
            $data['dir'] = $node->directReferrals;
        }

        if ($node->downstreamReach > 0) {
            $data['tot'] = $node->downstreamReach;
        }

        if ($node->onSharedEntity) {
            $data['ent'] = true;
        }

        if ($node->selfReferral) {
            $data['self'] = true;
        }

        if (! $redact && is_string($node->selfReason) && $node->selfReason !== '') {
            $data['self_reason'] = $node->selfReason;
        }

        if ($node->inCycle) {
            $data['cycle'] = true;
        }

        if ($node->position instanceof Coordinates) {
            $data['pos'] = [$node->position->x, $node->position->y, $node->position->z];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function referralSummary(ReferralNetworkSummary $network, bool $redact): array
    {
        $data = [
            // Client mode always ships a reversible handle, never the raw id:
            // a model-bound network id is a root user id, so it must not leak.
            // The controller resolves the handle for the detail fetch.
            'id' => $this->routableId($network->id, $redact),
            'size' => $network->size,
            'roots' => $this->displayIds($network->rootIds, $redact),
        ];

        if ($network->maxDepth > 0) {
            $data['max_depth'] = $network->maxDepth;
        }

        if ($network->maxDirectReferrals > 0) {
            $data['max_dir'] = $network->maxDirectReferrals;
        }

        if ($network->maxDownstreamReach > 0) {
            $data['max_tot'] = $network->maxDownstreamReach;
        }

        if ($network->selfReferralCount > 0) {
            $data['self_ref'] = $network->selfReferralCount;
        }

        if ($network->cycleCount > 0) {
            $data['cycle'] = $network->cycleCount;
        }

        if ($network->onEntityCount > 0) {
            $data['on_entity'] = $network->onEntityCount;
        }

        return $data;
    }

    /**
     * @return array{direct: list<array{id: string, count: int}>, downstream: list<array{id: string, count: int}>}
     */
    private function leaderboards(bool $redact): array
    {
        $leaderboards = $this->referrals()->leaderboards(15);

        if (! $redact) {
            return $leaderboards;
        }

        $redacted = [
            'direct' => [],
            'downstream' => [],
        ];

        foreach ($leaderboards as $metric => $entries) {
            foreach ($entries as $entry) {
                $redacted[$metric][] = [
                    'id' => $this->displayId($entry['id'], true),
                    'count' => $entry['count'],
                ];
            }
        }

        return $redacted;
    }

    private function referrals(): ReferralGraphSource
    {
        return $this->graphs->referralSource();
    }

    /**
     * Cached referral insights, with personal ids redacted in client mode.
     *
     * @return array<string, mixed>|null
     */
    private function insights(bool $redact): ?array
    {
        $source = $this->referrals();

        if (! $source instanceof GraphInsightSource) {
            return null;
        }

        $data = $source->insights()->toArray();

        if (! $redact) {
            return $data;
        }

        $data['top_referrers'] = $this->redactEntries($data['top_referrers'] ?? []);
        $data['bursts'] = $this->redactEntries($data['bursts'] ?? []);
        $data['biggest_networks'] = $this->handleEntries($data['biggest_networks'] ?? []);

        return $data;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function handleEntries(mixed $entries): array
    {
        if (! is_array($entries)) {
            return [];
        }

        $handled = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $data = [];

            foreach ($entry as $key => $value) {
                $data[(string) $key] = match (true) {
                    $key === 'id' && is_string($value) => $this->codec->handle($value),
                    in_array($key, self::PERSONAL_KEYS, true) => is_scalar($value) ? $this->displayId((string) $value, true) : null,
                    default => $value,
                };
            }

            $handled[] = $data;
        }

        return $handled;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function redactEntries(mixed $entries): array
    {
        if (! is_array($entries)) {
            return [];
        }

        $redacted = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $data = [];

            foreach ($entry as $key => $value) {
                $data[(string) $key] = ($key === 'id' || in_array($key, self::PERSONAL_KEYS, true)) && is_scalar($value)
                    ? $this->displayId((string) $value, true)
                    : $value;
            }

            $redacted[] = $data;
        }

        return $redacted;
    }
}
