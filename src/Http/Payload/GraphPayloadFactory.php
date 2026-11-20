<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Payload;

use SolutionForest\FilamentNetworkExplorer\Contracts\DeviceGraphSource;
use SolutionForest\FilamentNetworkExplorer\Contracts\GraphSearch;
use SolutionForest\FilamentNetworkExplorer\Contracts\ReferralGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\Coordinates;
use SolutionForest\FilamentNetworkExplorer\Data\DeviceCluster;
use SolutionForest\FilamentNetworkExplorer\Data\DeviceNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetwork;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNetworkSummary;
use SolutionForest\FilamentNetworkExplorer\Data\ReferralNode;
use SolutionForest\FilamentNetworkExplorer\Data\SearchResult;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * Builds the JSON read models served to the browser.
 *
 * Edges reference nodes by integer index, node id strings are only emitted
 * once, and optional zero/empty fields are omitted to keep payloads small.
 * Identifiers are replaced with stable redacted tokens in client mode.
 */
final class GraphPayloadFactory
{
    public function __construct(
        private readonly DeviceGraphSource $devices,
        private readonly ReferralGraphSource $referrals,
        private readonly GraphSearch $search,
        private readonly NetworkExplorerConfig $config,
    ) {}

    public function revision(): string
    {
        return md5(implode('|', [
            $this->devices->revision(),
            $this->referrals->revision(),
            $this->search->revision(),
        ]));
    }

    public function overview(bool $redact): GraphPayload
    {
        $scope = $this->scope();
        $clusters = [];
        $deviceTotal = 0;
        $accountTotal = 0;

        foreach ($this->devices->clusters($scope) as $summary) {
            $cluster = $this->devices->cluster($summary->id, $scope);

            if ($cluster instanceof DeviceCluster) {
                $clusters[] = $this->deviceCluster($cluster, $redact);
                $deviceTotal += $cluster->deviceCount;
                $accountTotal += $cluster->accountCount;
            }
        }

        $networks = [];
        $userTotal = 0;

        foreach ($this->referrals->networks($scope) as $network) {
            $networks[] = $this->referralSummary($network, $redact);
            $userTotal += $network->size;
        }

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'device_map' => [
                'clusters' => $clusters,
                'totals' => [
                    'clusters' => count($clusters),
                    'devices' => $deviceTotal,
                    'accounts' => $accountTotal,
                ],
            ],
            'referral' => [
                'networks' => $networks,
                'leaderboards' => $this->referrals->leaderboards(15),
                'totals' => [
                    'networks' => count($networks),
                    'users' => $userTotal,
                ],
            ],
        ];

        return $this->payload($data);
    }

    public function network(string $networkId, bool $redact): ?GraphPayload
    {
        $network = $this->referrals->network($networkId, $this->scope());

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
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'summary' => $this->referralSummary($network->summary, $redact),
            'nodes' => $nodes,
            'edges' => $edges,
        ];

        return $this->payload($data);
    }

    public function deviceAccounts(string $deviceId, bool $redact): ?GraphPayload
    {
        $device = $this->search->device($deviceId);

        if (! $device instanceof DeviceNode) {
            return null;
        }

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'device' => $this->deviceNode($device, $redact),
            'accounts' => $this->redactList($device->accounts, $redact),
        ];

        return $this->payload($data);
    }

    public function search(string $query, bool $redact): GraphPayload
    {
        $results = $this->search->search($query, 25);
        $items = [];

        foreach ($results as $result) {
            $items[] = $this->searchResult($result, $redact);
        }

        $data = [
            'mode' => $redact ? 'client' : 'admin',
            'redact_identifiers' => $redact,
            'query' => $query,
            'results' => $items,
        ];

        return $this->payload($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function payload(array $data): GraphPayload
    {
        $encoded = json_encode($data, JSON_THROW_ON_ERROR);

        return new GraphPayload(
            revision: $this->revision(),
            etag: md5($encoded),
            data: $data,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function deviceCluster(DeviceCluster $cluster, bool $redact): array
    {
        $indexes = [];
        $devices = [];

        foreach ($cluster->devices as $index => $device) {
            $indexes[$device->id] = $index;
            $devices[] = $this->deviceNode($device, $redact);
        }

        $edges = [];

        foreach ($cluster->links as $link) {
            $from = $indexes[$link->deviceA] ?? null;
            $to = $indexes[$link->deviceB] ?? null;

            if ($from === null || $to === null) {
                continue;
            }

            $edges[] = [$from, $to, $link->weight];
        }

        $data = [
            'id' => $this->redactId($cluster->id, $redact),
            'rank' => $cluster->rank,
            'device_count' => $cluster->deviceCount,
            'account_count' => $cluster->accountCount,
            'shared_account_count' => $cluster->sharedAccountCount,
            'duplicate_name_count' => $cluster->duplicateNameCount,
            'severity' => $cluster->severity,
            'devices' => $devices,
            'edges' => $edges,
        ];

        if ($cluster->center instanceof Coordinates) {
            $data['center'] = [$cluster->center->x, $cluster->center->y, $cluster->center->z];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function deviceNode(DeviceNode $device, bool $redact): array
    {
        $data = [
            'id' => $this->redactId($device->id, $redact),
            'model' => $device->model,
            'os' => $device->os,
            'account_count' => $device->accountCount,
        ];

        if (! $redact && $device->fingerprint !== '') {
            $data['fingerprint'] = $device->fingerprint;
        }

        if ($device->position instanceof Coordinates) {
            $data['pos'] = [$device->position->x, $device->position->y, $device->position->z];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function referralNode(ReferralNode $node, bool $redact): array
    {
        $data = [
            'id' => $this->redactId($node->id, $redact),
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

        if ($node->onSharedDevice) {
            $data['dev'] = true;
        }

        if ($node->selfReferral) {
            $data['self'] = true;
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
            // Network ids are aggregate grouping keys, not personal data; the
            // client explorer needs them to fetch a network by id. User roots
            // and node ids remain redacted.
            'id' => $network->id,
            'size' => $network->size,
            'roots' => $this->redactList($network->rootIds, $redact),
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

        if ($network->onDeviceCount > 0) {
            $data['on_device'] = $network->onDeviceCount;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function searchResult(SearchResult $result, bool $redact): array
    {
        $data = [
            'type' => $result->type,
            'id' => $this->redactId($result->id, $redact),
            'label' => $redact ? ucfirst($result->type).' '.$this->redactId($result->id, true) : $result->label,
        ];

        if ($result->contextId !== null && $result->contextId !== '') {
            $data['context'] = $this->redactId($result->contextId, $redact);
        }

        return $data;
    }

    private function scope(): GraphScope
    {
        return new GraphScope(limit: $this->config->maxNodesPerView());
    }

    private function redactId(string $id, bool $redact): string
    {
        if (! $redact) {
            return $id;
        }

        return 'redacted-'.substr(hash('sha256', $id), 0, 12);
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function redactList(array $ids, bool $redact): array
    {
        $result = [];

        foreach ($ids as $id) {
            $result[] = $this->redactId($id, $redact);
        }

        return $result;
    }
}
