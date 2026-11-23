<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Http\Payload;

use SolutionForest\FilamentNetworkExplorer\Data\GraphPayload;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Graph\GraphManager;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;

/**
 * Builds the JSON read models served to the browser.
 *
 * Each explorer has its own builder. This is the single entry point for the
 * controller: edges reference nodes by integer index, zero/empty fields are
 * omitted, and every id is masked by the builder in client mode.
 */
final readonly class GraphPayloadFactory extends Payloads
{
    public function __construct(
        GraphManager $graphs,
        NetworkExplorerConfig $config,
        ClientIdCodec $codec,
        private EntityMapPayloads $entityMap,
        private ReferralPayloads $referral,
        private FollowPayloads $follow,
        private SharedPayloads $shared,
        private SearchPayloads $search,
    ) {
        parent::__construct($graphs, $config, $codec);
    }

    public function revision(): string
    {
        return md5(implode('|', [
            $this->entityMap->revision(),
            $this->referral->revision(),
            $this->follow->revision(),
            $this->shared->revision(),
            $this->search->searchRevision(),
        ]));
    }

    public function overview(GraphScope $scope, bool $redact, bool $includeEntities = true, bool $includeReferrals = true): GraphPayload
    {
        return $this->payload([
            'entity_map' => $this->entityMap->overview($scope, $redact, $includeEntities),
            'referral' => $this->referral->overview($scope, $redact, $includeReferrals),
        ], $redact, md5($this->entityMap->revision().'|'.$this->referral->revision()));
    }

    public function cluster(string $clusterId, GraphScope $scope, bool $redact): ?GraphPayload
    {
        return $this->entityMap->cluster($clusterId, $scope, $redact);
    }

    public function network(string $networkId, GraphScope $scope, bool $redact): ?GraphPayload
    {
        return $this->referral->network($networkId, $scope, $redact);
    }

    public function entityAttributes(string $entityId, bool $redact): ?GraphPayload
    {
        return $this->entityMap->entityAttributes($entityId, $redact);
    }

    public function searchRevision(): string
    {
        return $this->search->searchRevision();
    }

    public function search(string $query, bool $redact, bool $includeEntities = true, bool $includeReferrals = true): GraphPayload
    {
        return $this->search->search($query, $redact, $includeEntities, $includeReferrals);
    }

    public function nodeSearch(string $graph, string $query, bool $redact): GraphPayload
    {
        return $this->search->nodeSearch($graph, $query, $redact);
    }

    public function followOverview(GraphScope $scope, bool $redact, ?string $graph = null): GraphPayload
    {
        return $this->follow->followOverview($scope, $redact, $graph);
    }

    public function followEgo(string $person, int $hops, GraphScope $scope, bool $redact, ?string $graph = null): ?GraphPayload
    {
        return $this->follow->followEgo($person, $hops, $scope, $redact, $graph);
    }

    public function sharedOverview(GraphScope $scope, bool $redact, ?string $graph = null): GraphPayload
    {
        return $this->shared->sharedOverview($scope, $redact, $graph);
    }

    public function sharedGroup(string $groupId, GraphScope $scope, bool $redact, ?string $graph = null): ?GraphPayload
    {
        return $this->shared->sharedGroup($groupId, $scope, $redact, $graph);
    }
}
